<?php
namespace OCA\DeepVault\Service;


use OCP\Http\Client\IClientService;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;

class DeepVaultClient {
    private IClientService $clientService;
    private IConfig $config;
    private ?int $lastTrialDaysRemaining = null;

    public function __construct(IClientService $clientService, IConfig $config) {
        $this->clientService = $clientService;
        $this->config = $config;
    }

    public function getEndpoint(): string {
        return rtrim($this->config->getAppValue('deepvault', 'api_endpoint', 'https://api.getdeepvault.com'), '/');
    }

    public function getApiKey(): string {
        return $this->config->getAppValue('deepvault', 'api_key', '');
    }

    public function getLibreSignMode(): string {
        $mode = $this->config->getAppValue('deepvault', 'libresign_mode', 'final');
        return in_array($mode, ['final', 'all', 'off'], true) ? $mode : 'final';
    }

    public static function isWitnessUiAllowed(IConfig $config, IGroupManager $groupManager, ?IUser $user): bool {
        if ($user === null) {
            return false;
        }
        $uid = $user->getUID();
        $visibility = $config->getAppValue('deepvault', 'ui_visibility', 'all');
        if ($visibility === 'admins') {
            return $groupManager->isAdmin($uid);
        }
        if ($visibility === 'groups') {
            $raw = $config->getAppValue('deepvault', 'allowed_groups', '');
            $groups = array_filter(array_map('trim', explode(',', $raw)), fn(string $g) => $g !== '');
            foreach ($groups as $gid) {
                if ($groupManager->isInGroup($uid, $gid)) {
                    return true;
                }
            }
            return false;
        }
        return true;
    }

    public static function deriveUuid(string $seed): string {
        $hash = md5($seed);
        return sprintf('%08s-%04s-%04x-%04x-%012s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            (hexdec(substr($hash, 12, 4)) & 0x0fff) | 0x4000,
            (hexdec(substr($hash, 16, 4)) & 0x3fff) | 0x8000,
            substr($hash, 20, 12)
        );
    }

    public function witness(
        string $fileName,
        string $fileHash,
        int $fileSize,
        string $meaning,
        string $actorId,
        string $actorRole,
        bool $mfaConfirmed,
        ?string $documentSubjectId = null
    ): array {
        $endpoint = $this->getEndpoint();
        $apiKey = $this->getApiKey();

        $payload = [
            'file_name' => $fileName,
            'file_hash' => $fileHash,
            'file_size' => $fileSize,
            'meaning_of_signature' => $meaning,
        ];
        if ($documentSubjectId !== null) {
            $payload['document_subject_id'] = $documentSubjectId;
        }


        $client = $this->clientService->newClient();
        $response = $client->post($endpoint . '/api/v1/integrations/nextcloud/witness', [
            'http_errors' => false,
            'headers' => [
                'Content-Type' => 'application/json',
                'X-API-Key' => $apiKey,
                'X-Actor-ID' => $actorId,
                'X-Actor-Role' => $actorRole,
                'X-MFA-Confirmed' => $mfaConfirmed ? 'true' : 'false',
            ],
            'body' => json_encode($payload),
        ]);

        $status = $response->getStatusCode();
        $body = $response->getBody();
        $decoded = json_decode($body, true);

        if ($status === 402) {
            return [
                'error' => is_array($decoded) ? ($decoded['error'] ?? $body) : trim($body),
                'payment_required' => true,
                'status_code' => 402,
            ];
        }
        if ($status >= 400) {
            return [
                'error' => is_array($decoded) ? ($decoded['error'] ?? $body) : (trim($body) ?: "HTTP {$status}"),
                'status_code' => $status,
            ];
        }

        return is_array($decoded) ? $decoded : [];
      }

    public function getLastTrialDaysRemaining(): ?int {
        return $this->lastTrialDaysRemaining;
    }

    public function getStatuses(array $subjectIds, string $actorId): array {
        $this->lastTrialDaysRemaining = null;
        $endpoint = $this->getEndpoint();
        $apiKey = $this->getApiKey();
        if (empty($apiKey) || empty($subjectIds)) {
            return [];
        }

        $client = $this->clientService->newClient();
        $response = $client->post($endpoint . '/api/v1/integrations/nextcloud/status', [
            'headers' => [
                'Content-Type' => 'application/json',
                'X-API-Key' => $apiKey,
                'X-Actor-ID' => $actorId,
                'X-Actor-Role' => 'auditor',
            ],
            'body' => json_encode([
                'subject_ids' => array_values($subjectIds),
            ]),
        ]);

        $daysHeader = trim($response->getHeader('X-DeepVault-Trial-Days-Remaining'));
        if ($daysHeader !== '' && is_numeric($daysHeader)) {
            $this->lastTrialDaysRemaining = (int)$daysHeader;
        }

        return json_decode($response->getBody(), true) ?? [];
    }

    public function signupSandbox(string $endpoint, string $companyName, string $adminEmail, string $instanceId = ''): array {
        $client = $this->clientService->newClient();
        $payload = [
            'company_name' => $companyName,
            'admin_email' => $adminEmail,
        ];
        if ($instanceId !== '') {
            $payload['instance_id'] = $instanceId;
        }
        $response = $client->post(rtrim($endpoint, '/') . '/api/v1/sandbox/signup', [
            'http_errors' => false,
            'headers' => [
                'Content-Type' => 'application/json',
            ],
            'body' => json_encode($payload),
        ]);

        $body = $response->getBody();
        $decoded = json_decode($body, true);
        if ($response->getStatusCode() >= 400) {
            return ['error' => is_array($decoded) ? ($decoded['error'] ?? $body) : trim($body)];
        }

        return is_array($decoded) ? $decoded : [];
    }

    public function createCheckoutSession(string $endpoint, string $returnUrl, string $email = '', string $actorId = ''): array {
        $headers = ['Content-Type' => 'application/json'];
        $apiKey = $this->getApiKey();
        if ($apiKey !== '' && $actorId !== '') {
            $headers['X-API-Key'] = $apiKey;
            $headers['X-Actor-ID'] = $actorId;
            $headers['X-Actor-Role'] = 'admin';
        }
        $client = $this->clientService->newClient();
        $response = $client->post(rtrim($endpoint, '/') . '/api/v1/billing/create-checkout-session', [
            'headers' => $headers,
            'body' => json_encode([
                'return_url' => $returnUrl,
                'customer_email' => $email,
            ]),
        ]);

        return json_decode($response->getBody(), true) ?? [];
    }

    public function fetchDossierHtml(string $subjectUuid, string $actorId, string $liveHash, string $fileName): array {
        $endpoint = $this->getEndpoint();
        $apiKey = $this->getApiKey();
        if ($apiKey === '') {
            return ['status' => 400, 'body' => 'DeepVault API key is not configured.'];
        }

        $url = sprintf(
            '%s/api/v1/vault/subjects/%s/dossier?current_hash=%s&current_name=%s',
            $endpoint,
            rawurlencode($subjectUuid),
            rawurlencode($liveHash),
            rawurlencode($fileName)
        );

        $client = $this->clientService->newClient();
        $response = $client->get($url, [
            'http_errors' => false,
            'headers' => [
                'X-API-Key' => $apiKey,
                'X-Actor-ID' => $actorId,
                'X-Actor-Role' => 'auditor',
            ],
        ]);

        return [
            'status' => $response->getStatusCode(),
            'body' => $response->getBody(),
        ];
    }

    public function fetchVaultCsv(string $path, string $actorId): string {
        $endpoint = $this->getEndpoint();
        $apiKey = $this->getApiKey();
        $client = $this->clientService->newClient();
        $response = $client->get($endpoint . $path, [
            'headers' => [
                'X-API-Key' => $apiKey,
                'X-Actor-ID' => $actorId,
                'X-Actor-Role' => 'auditor',
            ],
        ]);

        return $response->getBody();
    }
}
