<?php

declare(strict_types=1);

namespace ExcelleInsights\Sms\Tests\Unit\Providers\Infobip;

use ExcelleInsights\Sms\Providers\Infobip\InfobipResponseMapper;
use PHPUnit\Framework\TestCase;

final class InfobipResponseMapperTest extends TestCase
{
    private InfobipResponseMapper $mapper;

    protected function setUp(): void
    {
        $this->mapper = new InfobipResponseMapper();
    }

    public function testAcceptedGroups(): void
    {
        foreach (['ACCEPTED', 'PENDING', 'DELIVERED'] as $group) {
            self::assertTrue(
                $this->mapper->isAccepted(['status' => ['groupName' => $group]]),
                "Expected {$group} to be accepted",
            );
        }
    }

    public function testRejectedGroupsAreNotAccepted(): void
    {
        foreach (['REJECTED', 'UNDELIVERABLE', 'EXPIRED'] as $group) {
            self::assertFalse(
                $this->mapper->isAccepted(['status' => ['groupName' => $group]]),
                "Expected {$group} to be rejected",
            );
        }
    }

    public function testFallsBackToStatusName(): void
    {
        self::assertTrue($this->mapper->isAccepted(['status' => ['name' => 'PENDING_ACCEPTED']]));
        self::assertTrue($this->mapper->isAccepted(['status' => ['name' => 'DELIVERED_TO_HANDSET']]));
        self::assertFalse($this->mapper->isAccepted(['status' => ['name' => 'REJECTED_DESTINATION']]));
    }

    public function testExtractsMessages(): void
    {
        $messages = $this->mapper->extractMessages([
            'messages' => [
                ['messageId' => 'msg_1'],
                'invalid',
            ],
        ]);

        self::assertCount(1, $messages);
        self::assertSame('msg_1', $messages[0]['messageId']);
    }

    public function testGetMessageErrorPrefersErrorDescription(): void
    {
        $message = [
            'status' => ['description' => 'Status description'],
            'error' => ['description' => 'Error description'],
        ];

        self::assertSame('Error description', $this->mapper->getMessageError($message));
    }

    public function testGetMessageErrorFallsBackToStatus(): void
    {
        $message = [
            'status' => ['name' => 'PENDING_ACCEPTED'],
        ];

        self::assertSame('PENDING_ACCEPTED', $this->mapper->getMessageError($message));
        self::assertSame('Unknown Infobip error', $this->mapper->getMessageError([]));
    }

    public function testIsPermanentError(): void
    {
        self::assertTrue($this->mapper->isPermanentError(['error' => ['permanent' => true]]));
        self::assertFalse($this->mapper->isPermanentError(['error' => ['permanent' => false]]));
        self::assertFalse($this->mapper->isPermanentError([]));
    }

    public function testGetRequestError(): void
    {
        self::assertSame(
            'Invalid API key',
            $this->mapper->getRequestError([
                'requestError' => ['serviceException' => ['text' => 'Invalid API key']],
            ]),
        );
        self::assertNull($this->mapper->getRequestError([]));
    }
}
