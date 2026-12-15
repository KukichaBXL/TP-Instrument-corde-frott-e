<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\Admin\OrderNoteData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Note interne d'une commande (back-office).
 *
 * @extends AbstractType<OrderNoteData>
 */
final class OrderNoteFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('note', TextareaType::class, [
            'label' => 'Note interne',
            'required' => false,
            // Note actuelle affichée dans le champ (donnée du champ, non de l'objet : le DTO est en lecture seule).
            'data' => $options['current_note'],
            'help' => 'Visible des administrateurs seulement ; jamais du client ni des emails.',
            'attr' => ['rows' => 6, 'maxlength' => OrderNoteData::MAX_LENGTH],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => OrderNoteData::class,
            // Jeton avec état (session) : EasyAdmin ne charge pas csrf_protection_controller.js,
            // le jeton sans état « submit » (double cookie) serait refusé.
            'csrf_token_id' => 'admin_order_note',
            'current_note' => null,
            'empty_data' => static fn (FormInterface $form): OrderNoteData => new OrderNoteData($form->get('note')->getData()),
        ]);
        $resolver->setAllowedTypes('current_note', ['null', 'string']);
    }
}
