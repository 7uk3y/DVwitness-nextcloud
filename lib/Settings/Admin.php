<?php
namespace OCA\DeepVault\Settings;

use OCP\AppFramework\Http\TemplateResponse;
use OCP\Settings\ISettings;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\Util;

class Admin implements ISettings {
    private IConfig $config;
    private IURLGenerator $urlGenerator;
    private IRequest $request;

    public function __construct(IConfig $config, IURLGenerator $urlGenerator, IRequest $request) {
        $this->config = $config;
        $this->urlGenerator = $urlGenerator;
        $this->request = $request;
    }
    public function getForm(): TemplateResponse {
        Util::addScript('deepvault', 'settings');
        $proActivated = false;

        $incomingKey = trim((string)$this->request->getParam('api_key', ''));
        if ($incomingKey !== '' && str_starts_with($incomingKey, 'dv_live_')) {
            $this->config->setAppValue('deepvault', 'api_key', $incomingKey);
            $proActivated = true;
        }

        return new TemplateResponse('deepvault', 'settings', [
            'apiKey' => $this->config->getAppValue('deepvault', 'api_key', ''),
            'apiEndpoint' => $this->config->getAppValue('deepvault', 'api_endpoint', 'https://api.getdeepvault.com'),
            'uiVisibility' => $this->config->getAppValue('deepvault', 'ui_visibility', 'all'),
            'allowedGroups' => $this->config->getAppValue('deepvault', 'allowed_groups', ''),
            'libresignMode' => $this->config->getAppValue('deepvault', 'libresign_mode', 'final'),
            'trialActivated' => $this->config->getAppValue('deepvault', 'trial_activated', '0') === '1',
            'proActivated' => $proActivated || $this->request->getParam('pro_upgraded', '') === '1',
            'saveUrl' => $this->urlGenerator->linkToRoute('deepvault.settings.save'),
            'activateSandboxUrl' => $this->urlGenerator->linkToRoute('deepvault.settings.activateSandbox'),
            'checkoutUrl' => $this->urlGenerator->linkToRoute('deepvault.settings.startCheckout'),
            'manifestUrl' => $this->urlGenerator->linkToRoute('deepvault.settings.downloadManifest'),
            'auditDownloadUrl' => $this->urlGenerator->linkToRoute('deepvault.settings.downloadAudit'),
        ], '');
    }

    public function getSection(): string {
        return 'security'; // Places it under Administration -> Security
    }

    public function getPriority(): int {
        return 50;
    }
}
