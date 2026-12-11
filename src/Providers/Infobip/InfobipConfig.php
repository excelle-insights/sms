<?php

declare(strict_types=1);

namespace ExcelleInsights\Sms\Providers\Infobip;

class InfobipConfig
{
    private const BASE_URL = 'https://api.infobip.com';
    private const API_PATH = '/sms/3/messages';

    public function __construct(
        public readonly string $apiKey,
        public readonly ?string $senderId = null,
        public readonly string $baseUrl = self::BASE_URL,
        public readonly ?string $applicationId = null,
        public readonly ?string $entityId = null,
        public readonly string $apiPath = self::API_PATH,
    ) {
    }

    public function endpoint(): string
    {
        $baseUrl = rtrim($this->baseUrl, '/');

        return $baseUrl === '' ? self::BASE_URL : $baseUrl;
    }

    public function messagesPath(): string
    {
        $path = '/' . ltrim($this->apiPath, '/');

        return $path === '/' ? self::API_PATH : $path;
    }

    public function usesAdvancedTextApi(): bool
    {
        return str_contains($this->messagesPath(), '/sms/2/');
    }
}
