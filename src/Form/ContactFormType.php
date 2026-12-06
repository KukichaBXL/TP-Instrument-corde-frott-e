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
    public const SUBJECTS = ['Renseignement', 'Expertise', 'Entretien et réglage', 'Location', 'Autre'];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Votre nom',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'name', 'maxlength' => 100],
                'constraints' => [
                    new NotBlank(message: 'Veuillez indiquer votre nom.'),
                    new Length(max: 100, maxMessage: 'Le nom ne doit pas dépasser {{ limit }} caractères.'),
                ],
            ])
            ->add('email', EmailType::class, [
                'label' => 'Votre adresse e-mail',
                'empty_data' => '',
                'attr' => ['autocomplete' => 'email', 'maxlength' => 180],
                'constraints' => [
                    new NotBlank(message: 'Veuillez indiquer votre adresse e-mail.'),
                    new Email(message: "Cette adresse e-mail n'est pas valide."),
                    new Length(max: 180, maxMessage: "L'adresse e-mail ne doit pas dépasser {{ limit }} caractères."),
                ],
            ])
            ->add('subject', ChoiceType::class, [
                'label' => 'Objet de votre demande',
                'choices' => array_combine(self::SUBJECTS, self::SUBJECTS),
                'placeholder' => false,
                'invalid_message' => 'Veuillez choisir un objet dans la liste.',
                'constraints' => [
                    new Choice(choices: self::SUBJECTS, message: 'Veuillez choisir un objet dans la liste.'),
                ],
            ])
            ->add('message', TextareaType::class, [
                'label' => 'Votre message',
                'empty_data' => '',
                'attr' => ['rows' => 8, 'maxlength' => 3000],
                'constraints' => [
                    new NotBlank(message: 'Veuillez écrire votre message.'),
                    new Length(
                        min: 10,
                        max: 3000,
                        minMessage: 'Votre message doit contenir au moins {{ limit }} caractères.',
                        maxMessage: 'Votre message ne doit pas dépasser {{ limit }} caractères.',
                    ),
                ],
            ])
            // Pot de miel : masqué par CSS, un humain ne le remplit pas.
            ->add('website', TextType::class, [
                'label' => 'Ne pas remplir ce champ',
                'mapped' => false,
                'required' => false,
                'empty_data' => '',
                'row_attr' => ['class' => 'contact-form__trap'],
                'attr' => ['autocomplete' => 'off', 'tabindex' => '-1'],
            ]);
    }
}
