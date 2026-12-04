<?php
namespace OCA\DeepVault\Service;

use OCP\IConfig;
use OCP\IGroupManager;
use OCP\Notification\IManager;

class QuotaNotificationService {
    public function __construct(
        private IManager $notificationManager,
        private IGroupManager $groupManager,
        private IConfig $config,
    ) {
    }

    public function notifyIfNeeded(array $witnessResult, ?string $triggerUid = null): void {
        if (!empty($witnessResult['payment_required'])) {
            $this->dispatch('quota_lapsed', 'lapsed-' . date('Ymd'), [
                'reason' => (string)($witnessResult['error'] ?? 'Quota exhausted or trial expired.'),
            ], $triggerUid);
            return;
        }

        if (!empty($witnessResult['near_limit'])) {
            $used = (int)($witnessResult['seals_used'] ?? 0);
            $max = (int)($witnessResult['max_objects'] ?? 500);
            $notifiedForMax = (int)$this->config->getAppValue('deepvault', 'notified_90_max', '0');
            if ($notifiedForMax >= $max && $max > 0) {
                return;
            }
            $this->config->setAppValue('deepvault', 'notified_90_max', (string)$max);
            $this->dispatch('quota_warning', 'quota90-' . $max, [
                'used' => $used,
                'max' => $max,
            ], $triggerUid);
        }
    }

    private function dispatch(string $subject, string $objectId, array $params, ?string $triggerUid): void {
        $recipients = [];
        $adminGroup = $this->groupManager->get('admin');
        if ($adminGroup !== null) {
            foreach ($adminGroup->getUsers() as $adminUser) {
                $recipients[$adminUser->getUID()] = true;
            }
        }
        if ($triggerUid !== null && $triggerUid !== '') {
            $recipients[$triggerUid] = true;
        }

        foreach (array_keys($recipients) as $uid) {
            $notification = $this->notificationManager->createNotification();
            $notification->setApp('deepvault')
                ->setUser($uid)
                ->setDateTime(new \DateTime())
                ->setObject('quota', $objectId)
                ->setSubject($subject, $params);
            $this->notificationManager->notify($notification);
        }
    }
}
