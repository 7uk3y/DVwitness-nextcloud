<?php
namespace OCA\DeepVault\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCA\DeepVault\Http\HtmlResponse;
use OCP\AppFramework\Http\DataResponse;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCA\DeepVault\Service\DeepVaultClient;
use OCA\DeepVault\Service\QuotaNotificationService;

class WitnessController extends Controller {
    private IRootFolder $rootFolder;
    private IUserSession $userSession;
    private DeepVaultClient $client;
    private IConfig $config;
    private IGroupManager $groupManager;
    private IURLGenerator $urlGenerator;
    private QuotaNotificationService $quotaNotifier;

    public function __construct(string $appName, IRequest $request, IRootFolder $rootFolder, IUserSession $userSession, DeepVaultClient $client, IConfig $config, IGroupManager $groupManager, IURLGenerator $urlGenerator, QuotaNotificationService $quotaNotifier) {
        parent::__construct($appName, $request);
        $this->rootFolder = $rootFolder;
        $this->userSession = $userSession;
        $this->client = $client;
        $this->config = $config;
        $this->groupManager = $groupManager;
        $this->urlGenerator = $urlGenerator;
        $this->quotaNotifier = $quotaNotifier;
    }	

    private function hashNode(File $file): string {
        $stream = $file->fopen('rb');
        if (is_resource($stream)) {
            $ctx = hash_init('sha256');
            hash_update_stream($ctx, $stream);
            fclose($stream);
            return hash_final($ctx);
        }
        return hash('sha256', $file->getContent());
    }

    #[NoAdminRequired]
    public function witness(int $fileId, string $meaning, bool $mfaConfirmed): DataResponse {
        $user = $this->userSession->getUser();
        if (!$user) {
            return new DataResponse(['error' => 'Unauthorized'], 401);
        }
        if (!DeepVaultClient::isWitnessUiAllowed($this->config, $this->groupManager, $user)) {
            return new DataResponse(['error' => 'Forbidden'], 403);
        }

        $userFolder = $this->rootFolder->getUserFolder($user->getUID());
        $nodes = $userFolder->getById($fileId);
        if (empty($nodes)) {
            return new DataResponse(['error' => 'File not found'], 404);
        }

        $file = $nodes[0];
        if (!($file instanceof File)) {
            return new DataResponse(['error' => 'Not a file'], 400);
        }
        $fileHash = $this->hashNode($file);

        $actorUuid = DeepVaultClient::deriveUuid($user->getUID());
        $subjectUuid = DeepVaultClient::deriveUuid('nc-file:' . $file->getId());

        try {
            $result = $this->client->witness(
                $file->getName(),
                $fileHash,
                $file->getSize(),
                $meaning,
                $actorUuid,
                'physician',
                $mfaConfirmed,
                $subjectUuid
            );

            $this->quotaNotifier->notifyIfNeeded($result, $user->getUID());

            if (!empty($result['payment_required'])) {
                return new DataResponse([
                    'error' => $result['error'] ?? 'Quota exhausted or trial expired',
                    'payment_required' => true,
                ], 402);
            }
            if (!empty($result['error'])) {
                return new DataResponse(['error' => $result['error']], (int)($result['status_code'] ?? 500));
            }

            $result['dossier_url'] = $this->urlGenerator->linkToRoute('deepvault.witness.dossier', ['fileId' => $file->getId()]);

            return new DataResponse($result);
        } catch (\Exception $e) {
            return new DataResponse(['error' => $e->getMessage()], 500);
        }
    }

    #[NoAdminRequired]
    public function status(array $fileIds): DataResponse {
        $user = $this->userSession->getUser();
        if (!$user) {
            return new DataResponse(['error' => 'Unauthorized'], 401);
        }
        if (!DeepVaultClient::isWitnessUiAllowed($this->config, $this->groupManager, $user)) {
            return new DataResponse(['error' => 'Forbidden'], 403);
        }

        $actorUuid = DeepVaultClient::deriveUuid($user->getUID());
        $subjectToFile = [];
        foreach ($fileIds as $fid) {
            $fidInt = (int)$fid;
            if ($fidInt > 0) {
                $subjectToFile[DeepVaultClient::deriveUuid('nc-file:' . $fidInt)] = $fidInt;
            }
        }

        if (empty($subjectToFile)) {
            return new DataResponse(['statuses' => []]);
        }

        try {
            $raw = $this->client->getStatuses(array_keys($subjectToFile), $actorUuid);

            $trialDays = $this->client->getLastTrialDaysRemaining();
            if ($trialDays !== null && $trialDays <= 4) {
                $this->quotaNotifier->notifyTrialExpiring($trialDays, $user->getUID());
            }

            $result = [];
            $userFolder = $this->rootFolder->getUserFolder($user->getUID());
            foreach ($subjectToFile as $subjectUuid => $fidInt) {
                if (!empty($raw[$subjectUuid]['sealed'])) {
                    $entry = $raw[$subjectUuid];
                    $latestHash = (string)($entry['latest_hash'] ?? '');
                    $drifted = false;
                    $nodes = $userFolder->getById($fidInt);
                    if (!empty($nodes) && $nodes[0] instanceof File && $latestHash !== '') {
                        $liveHash = $this->hashNode($nodes[0]);
                        if (!hash_equals(strtolower($latestHash), strtolower($liveHash))) {
                            $drifted = true;
                            $entry['current_hash'] = $liveHash;
                        }
                    }
                    $entry['drifted'] = $drifted;
                    $entry['dossier_url'] = $this->urlGenerator->linkToRoute('deepvault.witness.dossier', ['fileId' => $fidInt]);
                    $result[(string)$fidInt] = $entry;
                }
            }
            return new DataResponse(['statuses' => $result]);
        } catch (\Throwable $e) {
            return new DataResponse(['statuses' => []]);
        }
    }

        #[NoAdminRequired]
    #[NoCSRFRequired]
    public function dossier(int $fileId): DataResponse|HtmlResponse {
        $user = $this->userSession->getUser();
        if (!$user) {
            return new DataResponse(['error' => 'Unauthorized'], 401);
        }
        if (!DeepVaultClient::isWitnessUiAllowed($this->config, $this->groupManager, $user)) {
            return new DataResponse(['error' => 'Forbidden'], 403);
        }

        $userFolder = $this->rootFolder->getUserFolder($user->getUID());
        $nodes = $userFolder->getById($fileId);
        if (empty($nodes) || !($nodes[0] instanceof File)) {
            return new DataResponse(['error' => 'File not found'], 404);
        }

        $file = $nodes[0];
        $liveHash = $this->hashNode($file);
        $actorUuid = DeepVaultClient::deriveUuid($user->getUID());
        $subjectUuid = DeepVaultClient::deriveUuid('nc-file:' . $file->getId());

        try {
            $res = $this->client->fetchDossierHtml($subjectUuid, $actorUuid, $liveHash, $file->getName());
            if ($res['status'] >= 400) {
                return new DataResponse(['error' => $res['body']], $res['status']);
            }
            $html = preg_replace(
                '/<div class="no-print"[^>]*>.*?<\/div>/s',
                '<div class="no-print" style="margin-bottom: 16px; color: #4a5568;"><b>Print / Save as PDF:</b> Press <code>Ctrl+P</code> (or <code>Cmd+P</code>).</div>',
                $res['body'],
                1
            ) ?? $res['body'];

            return new HtmlResponse($html);
        } catch (\Throwable $e) {
            return new DataResponse(['error' => $e->getMessage()], 502);
        }
    }
}
