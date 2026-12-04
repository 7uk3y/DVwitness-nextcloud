<?php
namespace OCA\DeepVault\AppInfo;

use OCA\DeepVault\Service\DeepVaultClient;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use OCP\Util;

class Application extends App implements IBootstrap {
    public function __construct(array $urlParams = []) {
        parent::__construct('deepvault', $urlParams);
    }

    public function register(IRegistrationContext $context): void {
        $context->registerEventListener(
            \OCA\Libresign\Events\SignedEvent::class,
            \OCA\DeepVault\Listener\LibreSignSignedListener::class
        );
        $context->registerNotifierService(\OCA\DeepVault\Notification\Notifier::class);
    }
 
    public function boot(IBootContext $context): void {
        $container = $context->getServerContainer();
        $config = $container->get(IConfig::class);
        $userSession = $container->get(IUserSession::class);
        $groupManager = $container->get(IGroupManager::class);

        if (DeepVaultClient::isWitnessUiAllowed($config, $groupManager, $userSession->getUser())) {
            Util::addScript('deepvault', 'fileactions');
        }
    }
}
