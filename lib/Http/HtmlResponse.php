<?php
namespace OCA\DeepVault\Http;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\Response;

class HtmlResponse extends Response {
    private string $html;

    public function __construct(string $html, int $statusCode = Http::STATUS_OK) {
        $this->html = $html;
        $this->setStatus($statusCode);
        $this->addHeader('Content-Type', 'text/html; charset=utf-8');
        $this->setContentSecurityPolicy(new ContentSecurityPolicy());
    }

    public function render(): string {
        return $this->html;
    }
}
