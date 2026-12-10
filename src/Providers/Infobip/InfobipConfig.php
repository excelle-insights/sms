<?php

declare(strict_types=1);

namespace ExcelleInsights\Sms\Providers\Infobip;

class InfobipConfig
{
    private const BASE_URL = 'https://api.infobip.com';

    public function __construct(
        public readonly string $apiKey,
        public readonly ?string $senderId = null,
        public readonly string $baseUrl = self::BASE_URL,
    ) {
    }

    public function endpoint(): string
    {
        $baseUrl = rtrim($this->baseUrl, '/');

        return $baseUrl === '' ? self::BASE_URL : $baseUrl;
    }
}
