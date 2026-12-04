<?php
namespace OCA\DeepVault\Listener;

use OCA\DeepVault\Service\DeepVaultClient;
use OCA\DeepVault\Service\QuotaNotificationService;
use OCA\Libresign\Enum\FileStatus;
use OCA\Libresign\Events\SignedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/** @template-implements IEventListener<SignedEvent> */
class LibreSignSignedListener implements IEventListener {
    public function __construct(
        private DeepVaultClient $client,
        private LoggerInterface $logger,
        private QuotaNotificationService $quotaNotifier,
    ) {
    }

    public function handle(Event $event): void {
        if (!($event instanceof SignedEvent)) {
            return;
        }

        $libreSignMode = $this->client->getLibreSignMode();
        if ($libreSignMode === 'off') {
            return;
        }

        if (empty($this->client->getApiKey())) {
            $this->logger->warning('[DeepVault] Skipping LibreSign auto-seal: API key not configured.');
            return;
        }

        try {
            $libreSignFile = $event->getLibreSignFile();
            if ($libreSignMode === 'final' && $libreSignFile->getStatusEnum() !== FileStatus::SIGNED) {
                return;
            }

            $signedFile = $event->getSignedFile();
            $signRequest = $event->getSignRequest();
            $owner = $event->getUser();

            $stream = $signedFile->fopen('rb');
            if (is_resource($stream)) {
                $ctx = hash_init('sha256');
                hash_update_stream($ctx, $stream);
                fclose($stream);
                $fileHash = hash_final($ctx);
            } else {
                $fileHash = hash('sha256', $signedFile->getContent());
            }

            $actorUuid = DeepVaultClient::deriveUuid($owner->getUID());
            $subjectUuid = DeepVaultClient::deriveUuid('nc-file:' . $signedFile->getId());

            $signerName = $signRequest->getDisplayName() ?: $owner->getDisplayName();
            $stage = $libreSignFile->getStatusEnum() === FileStatus::SIGNED ? 'FINAL_SIGNED' : 'PARTIAL_SIGNED';
            $serial = $event->getCertificateSerialNumber();
            $meaning = sprintf(
                'LibreSign %s by %s%s',
                $stage,
                $signerName,
                $serial ? " (Cert: $serial)" : ''
            );

            $result = $this->client->witness(
                $signedFile->getName(),
                $fileHash,
                (int)$signedFile->getSize(),
                $meaning,
                $actorUuid,
                'physician',
                true,
                $subjectUuid
            );

            $this->quotaNotifier->notifyIfNeeded($result, $owner->getUID());

            if (!empty($result['error'])) {
                $this->logger->warning('[DeepVault] LibreSign auto-seal blocked: ' . $result['error']);
                return;
            }

            $this->logger->info('[DeepVault] Sealed LibreSign document', [
                'file' => $signedFile->getName(),
                'audit_log_id' => $result['audit_log_id'] ?? null,
                'subject_id' => $subjectUuid,
            ]);
        } catch (\Throwable $e) {
            $this->logger->error('[DeepVault] LibreSign auto-seal failed: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
        }
    }
}
