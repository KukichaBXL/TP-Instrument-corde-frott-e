<?php

declare(strict_types=1);

namespace App\Tests\Dto;

use App\Dto\ContactMessage;
use PHPUnit\Framework\TestCase;

final class ContactMessageTest extends TestCase
{
    public function testFromFormDataRogneLesEspacesEtIgnoreLesTypesInattendus(): void
    {
        $message = ContactMessage::fromFormData([
            'name' => '  Camille ',
            'email' => ' camille@client.test ',
            'subject' => 'Autre',
            'message' => "  Bonjour\n",
            'website' => 'ignoré',
        ]);

        self::assertSame('Camille', $message->name);
        self::assertSame('camille@client.test', $message->email);
        self::assertSame('Autre', $message->subject);
        self::assertSame('Bonjour', $message->message);
        self::assertSame('', ContactMessage::fromFormData(['name' => ['x']])->name);
    }
}
