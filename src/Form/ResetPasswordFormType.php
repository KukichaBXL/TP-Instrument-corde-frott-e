<?php

declare(strict_types=1);

namespace App\Form;

use App\Validator\StrongPassword;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Choix du nouveau mot de passe après un lien de réinitialisation. Sans `data_class`.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ResetPasswordFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('newPassword', RepeatedType::class, [
            'type' => PasswordType::class,
            'empty_data' => '',
            'first_options' => [
                'label' => 'Nouveau mot de passe',
                'help' => '8 caractères minimum, dont au moins un chiffre et un caractère spécial.',
                'attr' => ['autocomplete' => 'new-password'],
            ],
            'second_options' => ['label' => 'Confirmer le nouveau mot de passe', 'attr' => ['autocomplete' => 'new-password']],
            'invalid_message' => 'Les deux mots de passe doivent être identiques.',
            'constraints' => [new StrongPassword()],
        ]);
    }
}
