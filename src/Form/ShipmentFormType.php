<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\Admin\ShipmentData;
use App\Enum\Carrier;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Expédition d'une commande (back-office). Le jeton CSRF est celui, natif, du formulaire Symfony (dans le corps).
 *
 * @extends AbstractType<ShipmentData>
 */
final class ShipmentFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('carrier', EnumType::class, [
                'label' => 'Transporteur',
                'class' => Carrier::class,
                'choice_label' => static fn (Carrier $carrier): string => $carrier->label(),
                'placeholder' => 'Choisir un transporteur',
            ])
            ->add('trackingNumber', TextType::class, [
                'label' => 'Numéro de suivi',
                'required' => false,
                'help' => 'Obligatoire, sauf pour une remise en main propre.',
                'attr' => ['maxlength' => 100, 'autocomplete' => 'off'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => ShipmentData::class,
            // Jeton avec état (session) : EasyAdmin ne charge pas csrf_protection_controller.js,
            // le jeton sans état « submit » (double cookie) serait refusé.
            'csrf_token_id' => 'admin_order_shipment',
            'empty_data' => static fn (FormInterface $form): ShipmentData => new ShipmentData(
                $form->get('carrier')->getData(),
                $form->get('trackingNumber')->getData(),
            ),
        ]);
    }
}
