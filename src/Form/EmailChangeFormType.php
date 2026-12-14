<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Demande de changement d'adresse e-mail : nouvelle adresse + mot de passe actuel. Sans `data_class`.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class EmailChangeFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('newEmail', EmailType::class, [
                'label' => 'form.email_change.new_email',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'email'],
                'constraints' => [
                    new NotBlank(message: 'validator.email_change.blank'),
                    new Email(message: 'validator.email_invalid'),
                    new Length(max: 180),
                ],
            ])
            ->add('currentPassword', PasswordType::class, [
                'label' => 'form.current_password',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'current-password'],
                'constraints' => [
                    new NotBlank(message: 'validator.password.current_blank'),
                    new UserPassword(message: 'validator.password.current_wrong'),
                ],
            ]);
    }
}
