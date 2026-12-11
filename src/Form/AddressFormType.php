<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Address;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Intl\Countries;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Formulaire du carnet d'adresses (entité `Address`). Le pays est limité aux pays livrés.
 *
 * @extends AbstractType<Address>
 */
final class AddressFormType extends AbstractType
{
    /**
     * @param list<string> $shippingCountries codes ISO des pays livrés (paramètre `app.shipping_countries`)
     */
    public function __construct(
        #[Autowire('%app.shipping_countries%')] private readonly array $shippingCountries,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('label', TextType::class, [
                'label' => 'Libellé (facultatif)',
                'required' => false,
                'help' => 'Par exemple « Domicile » ou « Atelier ».',
                'attr' => ['maxlength' => 50],
            ])
            ->add('firstName', TextType::class, ['label' => 'Prénom', 'attr' => ['autocomplete' => 'given-name', 'maxlength' => 100]])
            ->add('lastName', TextType::class, ['label' => 'Nom', 'attr' => ['autocomplete' => 'family-name', 'maxlength' => 100]])
            ->add('company', TextType::class, [
                'label' => 'Société (facultatif)',
                'required' => false,
                'attr' => ['autocomplete' => 'organization', 'maxlength' => 100],
            ])
            ->add('line1', TextType::class, ['label' => 'Adresse', 'attr' => ['autocomplete' => 'address-line1', 'maxlength' => 255]])
            ->add('line2', TextType::class, [
                'label' => "Complément d'adresse (facultatif)",
                'required' => false,
                'attr' => ['autocomplete' => 'address-line2', 'maxlength' => 255],
            ])
            ->add('postalCode', TextType::class, ['label' => 'Code postal', 'attr' => ['autocomplete' => 'postal-code', 'maxlength' => 20]])
            ->add('city', TextType::class, ['label' => 'Ville', 'attr' => ['autocomplete' => 'address-level2', 'maxlength' => 100]])
            ->add('countryCode', ChoiceType::class, [
                'label' => 'Pays',
                'choices' => $this->countryChoices(),
                'placeholder' => 'Choisir un pays',
                'invalid_message' => 'Nous ne livrons pas ce pays.',
                'attr' => ['autocomplete' => 'country'],
            ])
            ->add('phone', TelType::class, [
                'label' => 'Téléphone (facultatif)',
                'required' => false,
                'attr' => ['autocomplete' => 'tel', 'maxlength' => 30],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Address::class]);
    }

    /**
     * @return array<string, string> nom du pays => code ISO
     */
    private function countryChoices(): array
    {
        $choices = [];
        foreach ($this->shippingCountries as $code) {
            $choices[Countries::getName($code, 'fr')] = $code;
        }
        ksort($choices, \SORT_LOCALE_STRING);

        return $choices;
    }
}
