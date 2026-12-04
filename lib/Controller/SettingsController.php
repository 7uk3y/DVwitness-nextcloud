<?php
namespace OCA\DeepVault\Controller;

use OCA\DeepVault\Service\DeepVaultClient;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUserSession;

class SettingsController extends Controller {
    private IConfig $config;
    private DeepVaultClient $client;
    private IUserSession $userSession;

    public function __construct(string $appName, IRequest $request, IConfig $config, DeepVaultClient $client, IUserSession $userSession) {
        parent::__construct($appName, $request);
        $this->config = $config;
        $this->client = $client;
        $this->userSession = $userSession;
    }

    /**
     * @NoAdminRequired
     */
    public function index(): TemplateResponse {
        return new TemplateResponse('deepvault', 'settings', [
            'apiKey' => $this->config->getAppValue('deepvault', 'api_key', ''),
            'apiEndpoint' => $this->config->getAppValue('deepvault', 'api_endpoint', 'https://api.getdeepvault.com'),
            'uiVisibility' => $this->config->getAppValue('deepvault', 'ui_visibility', 'all'),
            'allowedGroups' => $this->config->getAppValue('deepvault', 'allowed_groups', ''),
            'libresignMode' => $this->config->getAppValue('deepvault', 'libresign_mode', 'final'),
        ]);
    }

    public function save(string $apiKey = '', string $apiEndpoint = '', string $uiVisibility = 'all', string $allowedGroups = '', string $libresignMode = 'final'): DataResponse {
        $visibility = in_array($uiVisibility, ['all', 'admins', 'groups'], true) ? $uiVisibility : 'all';
        $groups = implode(', ', array_filter(array_map('trim', explode(',', $allowedGroups)), fn(string $g) => $g !== ''));
        $lsMode = in_array($libresignMode, ['final', 'all', 'off'], true) ? $libresignMode : 'final';

        $this->config->setAppValue('deepvault', 'api_key', trim($apiKey));
        $this->config->setAppValue('deepvault', 'api_endpoint', rtrim(trim($apiEndpoint), '/'));
        $this->config->setAppValue('deepvault', 'ui_visibility', $visibility);
        $this->config->setAppValue('deepvault', 'allowed_groups', $groups);
        $this->config->setAppValue('deepvault', 'libresign_mode', $lsMode);
        return new DataResponse(['status' => 'saved']);
    }

    public function activateSandbox(string $apiEndpoint = '', string $companyName = '', string $adminEmail = ''): DataResponse {
        $endpoint = trim($apiEndpoint) !== '' ? rtrim(trim($apiEndpoint), '/') : $this->client->getEndpoint();
        $user = $this->userSession->getUser();
        $company = trim($companyName) !== '' ? trim($companyName) : ('Nextcloud (' . (gethostname() ?: 'workspace') . ')');
        $email = trim($adminEmail) !== '' ? trim($adminEmail) : ($user?->getEMailAddress() ?: (($user?->getUID() ?? 'admin') . '@nextcloud.local'));


        $instanceId = (string)$this->config->getSystemValue('instanceid', '');

        try {
            $res = $this->client->signupSandbox($endpoint, $company, $email, $instanceId);
            if (!empty($res['error'])) {
                return new DataResponse(['error' => $res['error']], 409);
            }
            if (empty($res['api_key'])) {
                return new DataResponse(['error' => 'Sandbox signup did not return an API key'], 502);
            }
            $apiKey = trim((string)$res['api_key']);
            $this->config->setAppValue('deepvault', 'api_endpoint', $endpoint);
            $this->config->setAppValue('deepvault', 'api_key', $apiKey);
            $this->config->setAppValue('deepvault', 'trial_activated', '1');

            return new DataResponse([
                'status' => 'activated',
                'apiKey' => $apiKey,
                'tenantId' => $res['tenant_id'] ?? '',
                'message' => $res['message'] ?? '14-Day Free Trial activated',
            ]);
        } catch (\Throwable $e) {
            return new DataResponse(['error' => $e->getMessage()], 500);
        }
    }

    public function startCheckout(string $returnUrl = '', string $apiEndpoint = ''): DataResponse {
        $endpoint = trim($apiEndpoint) !== '' ? rtrim(trim($apiEndpoint), '/') : $this->client->getEndpoint();
        $user = $this->userSession->getUser();
        $email = $user?->getEMailAddress() ?: '';
        $actorUuid = DeepVaultClient::deriveUuid($user ? $user->getUID() : 'admin');
        $cleanReturn = trim($returnUrl) !== '' ? trim($returnUrl) : '';

        try {
            $res = $this->client->createCheckoutSession($endpoint, $cleanReturn, $email, $actorUuid);
            if (empty($res['checkout_url'])) {
                return new DataResponse(['error' => 'Failed to create Stripe checkout URL'], 502);
            }
            return new DataResponse(['checkoutUrl' => $res['checkout_url']]);
        } catch (\Throwable $e) {
            return new DataResponse(['error' => $e->getMessage()], 500);
        }
    }

    #[NoCSRFRequired]
    public function downloadManifest(): DataDownloadResponse|DataResponse {
        return $this->proxyCsv('/api/v1/vault/manifest', 'deepvault_manifest.csv');
    }

    #[NoCSRFRequired]
    public function downloadAudit(): DataDownloadResponse|DataResponse {
        return $this->proxyCsv('/api/v1/vault/audit/download', 'deepvault_cryptographic_ledger.csv');
    }

    private function proxyCsv(string $path, string $filename): DataDownloadResponse|DataResponse {
        if ($this->client->getApiKey() === '') {
            return new DataResponse(['error' => 'DeepVault API key is not configured'], 400);
        }
        $user = $this->userSession->getUser();
        $actorUuid = DeepVaultClient::deriveUuid($user ? $user->getUID() : 'admin');
        try {
            $csv = $this->client->fetchVaultCsv($path, $actorUuid);
            return new DataDownloadResponse($csv, $filename, 'text/csv; charset=utf-8');
        } catch (\Throwable $e) {
            return new DataResponse(['error' => $e->getMessage()], 502);
        }
    }
}    
