<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Formulaire de contact. Sans `data_class` : le résultat est un tableau converti ensuite en `ContactMessage`.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ContactFormType extends AbstractType
{
    /** Valeurs envoyées à la maison (en français, la boutique est francophone). */
    public const SUBJECTS = ['Renseignement', 'Expertise', 'Entretien et réglage', 'Location', 'Autre'];

    /** Clé de traduction du libellé affiché dans la liste, par objet. */
    private const SUBJECT_KEYS = [
        'Renseignement' => 'contact.subject.inquiry',
        'Expertise' => 'contact.subject.appraisal',
        'Entretien et réglage' => 'contact.subject.maintenance',
        'Location' => 'contact.subject.rental',
        'Autre' => 'contact.subject.other',
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'form.contact.name',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'name', 'maxlength' => 100],
                'constraints' => [
                    new NotBlank(message: 'validator.contact.name_blank'),
                    new Length(max: 100, maxMessage: 'validator.last_name_max'),
                ],
            ])
            ->add('email', EmailType::class, [
                'label' => 'form.contact.email',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'email', 'maxlength' => 180],
                'constraints' => [
                    new NotBlank(message: 'validator.contact.email_blank'),
                    new Email(message: 'validator.email_invalid'),
                    new Length(max: 180, maxMessage: 'validator.email_max'),
                ],
            ])
            ->add('subject', ChoiceType::class, [
                'label' => 'form.contact.subject',
                'choices' => array_combine(self::SUBJECTS, self::SUBJECTS),
                'choice_label' => static fn (string $subject): string => self::SUBJECT_KEYS[$subject],
                'placeholder' => false,
                'invalid_message' => 'validator.contact.subject_invalid',
                'constraints' => [
                    new Choice(choices: self::SUBJECTS, message: 'validator.contact.subject_invalid'),
                ],
            ])
            ->add('message', TextareaType::class, [
                'label' => 'form.contact.message',
                'empty_data' => '',
                'attr' => ['rows' => 8, 'maxlength' => 3000],
                'constraints' => [
                    new NotBlank(message: 'validator.contact.message_blank'),
                    new Length(
                        min: 10,
                        max: 3000,
                        minMessage: 'validator.contact.message_min',
                        maxMessage: 'validator.contact.message_max',
                    ),
                ],
            ])
            // Pot de miel : masqué par CSS, un humain ne le remplit pas.
            ->add('website', TextType::class, [
                'label' => 'form.contact.trap',
                'mapped' => false,
                'required' => false,
                'empty_data' => '',
                'row_attr' => ['class' => 'contact-form__trap'],
                'attr' => ['autocomplete' => 'off', 'tabindex' => '-1'],
            ]);
    }
}
