<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Entity\ContactRequest;
use App\Factory\ContactRequestFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class PurgeContactRequestsCommandTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private function preparer(): CommandTester
    {
        $ancien = ContactRequestFactory::createOne();
        ContactRequestFactory::createOne();
        // `createdAt` n'a pas de setter : on vieillit le message directement en base.
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement('UPDATE contact_request SET created_at = :d WHERE id = :id', [
            'd' => (new \DateTimeImmutable('-13 months'))->format('Y-m-d H:i:s'),
            'id' => $ancien->getId(),
        ]);
        $em->clear();

        return new CommandTester((new Application(self::bootKernel()))->find('app:contact:purge'));
    }

    private function nombre(): int
    {
        return \count(self::getContainer()->get(EntityManagerInterface::class)->getRepository(ContactRequest::class)->findAll());
    }

    public function testLaPurgeSupprimeSeulementLesMessagesDeBeaucoupPlusDeDouzeMois(): void
    {
        $tester = $this->preparer();

        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 message(s) de contact supprimés', $tester->getDisplay());
        self::assertSame(1, $this->nombre());
    }

    public function testDryRunNeSupprimeRien(): void
    {
        $tester = $this->preparer();

        $tester->execute(['--dry-run' => true]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 message(s) de contact seraient supprimés', $tester->getDisplay());
        self::assertSame(2, $this->nombre());
    }
}
