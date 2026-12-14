<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Demande de lien de réinitialisation : une adresse e-mail. Sans `data_class`.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ForgotPasswordFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('email', EmailType::class, [
            'label' => 'form.email',
            'empty_data' => '',
            'attr' => ['autocomplete' => 'email'],
            'constraints' => [
                new NotBlank(message: 'validator.forgot.email_blank'),
                new Email(message: 'validator.email_invalid'),
                new Length(max: 180),
            ],
        ]);
    }
}
