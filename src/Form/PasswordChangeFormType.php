<?php

declare(strict_types=1);

namespace App\Form;

use App\Validator\StrongPassword;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Formulaire de changement de mot de passe. Sans `data_class` : le résultat est converti ensuite en
 * `PasswordChangeRequest`.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class PasswordChangeFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('currentPassword', PasswordType::class, [
                'label' => 'form.current_password',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'current-password'],
                'constraints' => [
                    new NotBlank(message: 'validator.password.current_blank'),
                    new UserPassword(message: 'validator.password.current_wrong'),
                ],
            ])
            ->add('newPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'empty_data' => '',
                'first_options' => [
                    'label' => 'form.new_password',
                    'help' => 'form.password_help',
                    'attr' => ['autocomplete' => 'new-password'],
                ],
                'second_options' => ['label' => 'form.new_password_confirm', 'attr' => ['autocomplete' => 'new-password']],
                'invalid_message' => 'validator.password.mismatch',
                'constraints' => [new StrongPassword()],
            ]);
    }
}
