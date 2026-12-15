<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\Admin\StockAdjustment;
use App\Enum\StockAdjustmentReason;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Ajustement manuel de stock (back-office) : variation signée, motif, commentaire.
 * Le jeton CSRF est celui, natif, du formulaire Symfony.
 *
 * @extends AbstractType<StockAdjustment>
 */
final class StockAdjustmentFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('delta', IntegerType::class, [
                'label' => 'Variation',
                'help' => 'Nombre signé : +5 pour une réception, -2 pour une casse.',
                'attr' => ['step' => 1, 'inputmode' => 'numeric'],
            ])
            ->add('reason', EnumType::class, [
                'label' => 'Motif',
                'class' => StockAdjustmentReason::class,
                'choice_label' => static fn (StockAdjustmentReason $reason): string => $reason->label(),
                'placeholder' => 'Choisir un motif',
            ])
            ->add('comment', TextType::class, [
                'label' => 'Commentaire',
                'required' => false,
                'help' => 'Obligatoire si le motif est « Autre ».',
                'attr' => ['maxlength' => 255],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => StockAdjustment::class,
            // Jeton avec état (session) : EasyAdmin ne charge pas csrf_protection_controller.js,
            // le jeton sans état « submit » (double cookie) serait refusé.
            'csrf_token_id' => 'admin_stock_adjustment',
            'empty_data' => static fn (FormInterface $form): StockAdjustment => new StockAdjustment(
                (int) $form->get('delta')->getData(),
                $form->get('reason')->getData(),
                $form->get('comment')->getData(),
            ),
        ]);
    }
}
