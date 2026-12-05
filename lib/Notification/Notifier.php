<?php
namespace OCA\DeepVault\Notification;

use OCP\IURLGenerator;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;

class Notifier implements INotifier {
    public function __construct(
        private IURLGenerator $urlGenerator,
    ) {
    }

    public function getID(): string {
        return 'deepvault';
    }

    public function getName(): string {
        return 'DeepVault Witness';
    }

    public function prepare(INotification $notification, string $languageCode): INotification {
        if ($notification->getApp() !== 'deepvault') {
            throw new \InvalidArgumentException('Unsupported app');
        }

        $params = $notification->getSubjectParameters();
        $settingsUrl = $this->urlGenerator->getAbsoluteURL('/settings/admin/security');
        $notification->setLink($settingsUrl);

        if ($notification->getSubject() === 'quota_warning') {
            $used = (int)($params['used'] ?? 0);
            $max = (int)($params['max'] ?? 500);
            $notification->setRichSubject(
                'DeepVault seal quota at 90% ({used}/{max})',
                ['used' => ['type' => 'highlight', 'id' => (string)$used, 'name' => (string)$used],
                 'max' => ['type' => 'highlight', 'id' => (string)$max, 'name' => (string)$max]]
            );
            $notification->setRichMessage(
                "You have used {$used} of {$max} cryptographic seals. Upgrade in Administration -> Security -> DeepVault to avoid sealing interruption."
            );
            return $notification;
        }

        if ($notification->getSubject() === 'quota_lapsed') {
            $notification->setRichSubject('DeepVault sealing paused (read-only mode)');
            $notification->setRichMessage(
                (string)($params['reason'] ?? 'Your trial expired or seal quota is exhausted. Existing dossiers and CSV exports remain accessible. Upgrade to Pro in Administration -> Security.')
            );
            return $notification;
        }

        if ($notification->getSubject() === 'trial_expiring') {
            $days = max(0, (int)($params['days'] ?? 0));
            $subject = $days === 0
                ? 'DeepVault free trial ends today'
                : 'DeepVault free trial ends in {days} day(s)';
            $notification->setRichSubject(
                $subject,
                ['days' => ['type' => 'highlight', 'id' => (string)$days, 'name' => (string)$days]]
            );
            $notification->setRichMessage(
                'Upgrade to Pro in Administration -> Security -> DeepVault to continue sealing new documents without interruption. Existing dossiers and CSV exports always remain accessible.'
            );
            return $notification;
        }

        throw new \InvalidArgumentException('Unknown notification subject');
    }
}
