<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Formulaire de profil. Sans `data_class` : le résultat est converti ensuite en `ProfileData`.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ProfileFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('firstName', TextType::class, [
                'label' => 'Prénom',
                'required' => false,
                'empty_data' => '',
                'attr' => ['autocomplete' => 'given-name', 'maxlength' => 100],
                'constraints' => [new Length(max: 100, maxMessage: 'Le prénom ne doit pas dépasser {{ limit }} caractères.')],
            ])
            ->add('lastName', TextType::class, [
                'label' => 'Nom',
                'required' => false,
                'empty_data' => '',
                'attr' => ['autocomplete' => 'family-name', 'maxlength' => 100],
                'constraints' => [new Length(max: 100, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.')],
            ])
            ->add('phone', TelType::class, [
                'label' => 'Téléphone',
                'required' => false,
                'empty_data' => '',
                'attr' => ['autocomplete' => 'tel', 'maxlength' => 30],
                'constraints' => [new Regex(pattern: User::PHONE_PATTERN, message: "Ce numéro de téléphone n'est pas valide.")],
            ]);
    }
}
