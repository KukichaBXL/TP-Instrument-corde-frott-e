<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Address;
use App\Entity\User;
use App\ValueObject\PostalAddress;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\UuidV7;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class AddressTest extends KernelTestCase
{
    private function adresseValide(): Address
    {
        return (new Address(new User()))
            ->setFirstName('Camille')
            ->setLastName('Dupont')
            ->setLine1('8, rue Haute')
            ->setPostalCode('1000')
            ->setCity('Bruxelles')
            ->setCountryCode('BE');
    }

    /**
     * @return list<string> chemins des propriétés en erreur
     */
    private function proprietesEnErreur(Address $adresse): array
    {
        $violations = self::getContainer()->get(ValidatorInterface::class)->validate($adresse);

        return array_values(array_unique(array_map(static fn ($v): string => $v->getPropertyPath(), iterator_to_array($violations))));
    }

    public function testUneAdresseNeuveALIdentifiantUuidV7EtNEstPasParDefaut(): void
    {
        $adresse = new Address(new User());

        self::assertInstanceOf(UuidV7::class, $adresse->getId());
        self::assertFalse($adresse->isDefault());
    }

    public function testLesChainesSontRogneesEtLesChainesVidesDeviennentNull(): void
    {
        $adresse = $this->adresseValide()
            ->setLabel('   ')
            ->setCompany('')
            ->setLine2("  Bâtiment B \n")
            ->setPhone('  ')
            ->setCity('  Bruxelles  ');

        self::assertNull($adresse->getLabel());
        self::assertNull($adresse->getCompany());
        self::assertSame('Bâtiment B', $adresse->getLine2());
        self::assertNull($adresse->getPhone());
        self::assertSame('Bruxelles', $adresse->getCity());
    }

    public function testLesChampsObligatoiresNullDeviennentDesChainesVides(): void
    {
        $adresse = $this->adresseValide()->setFirstName(null)->setLine1(null)->setCountryCode(null);

        self::assertSame('', $adresse->getFirstName());
        self::assertSame('', $adresse->getLine1());
        self::assertSame('', $adresse->getCountryCode());
    }

    public function testLeCodePaysEstMisEnMajusculesEtRogne(): void
    {
        self::assertSame('CH', $this->adresseValide()->setCountryCode(' ch ')->getCountryCode());
    }

    public function testToPostalAddressCopieTousLesChamps(): void
    {
        $adresse = $this->adresseValide()->setCompany('Quatuor')->setLine2('Bât. B')->setPhone('+32 2 123 45 67');

        $copie = $adresse->toPostalAddress();

        self::assertEquals(
            new PostalAddress('Camille', 'Dupont', 'Quatuor', '8, rue Haute', 'Bât. B', '1000', 'Bruxelles', 'BE', '+32 2 123 45 67'),
            $copie,
        );
    }

    public function testUneAdresseCompleteEstValide(): void
    {
        self::assertSame([], $this->proprietesEnErreur($this->adresseValide()));
    }

    public function testLesChampsObligatoiresVidesSontRefuses(): void
    {
        $erreurs = $this->proprietesEnErreur(new Address(new User()));

        foreach (['firstName', 'lastName', 'line1', 'postalCode', 'city', 'countryCode'] as $champ) {
            self::assertContains($champ, $erreurs, \sprintf('Le champ « %s » vide doit être refusé.', $champ));
        }
    }

    public function testUnCodePaysInexistantEstRefuseParLaContrainteCountry(): void
    {
        self::assertContains('countryCode', $this->proprietesEnErreur($this->adresseValide()->setCountryCode('XX')));
    }

    public function testUnTelephoneInvalideEstRefuse(): void
    {
        self::assertContains('phone', $this->proprietesEnErreur($this->adresseValide()->setPhone('pas un numéro')));
        self::assertSame([], $this->proprietesEnErreur($this->adresseValide()->setPhone('+32 (0)2 123.45.67')));
    }

    public function testLesLongueursMaximalesSontControlees(): void
    {
        $erreurs = $this->proprietesEnErreur($this->adresseValide()->setLabel(str_repeat('a', 51))->setCity(str_repeat('v', 101)));

        self::assertContains('label', $erreurs);
        self::assertContains('city', $erreurs);
    }
}
