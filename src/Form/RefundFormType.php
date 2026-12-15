<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\Admin\RefundData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Remboursement d'une commande (back-office) : motif interne et remise en stock (cochée par défaut).
 *
 * @extends AbstractType<RefundData>
 */
final class RefundFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('reason', TextType::class, [
                'label' => 'Motif (interne)',
                'required' => false,
                'help' => 'Jamais communiqué au client.',
                'attr' => ['maxlength' => 255],
            ])
            ->add('restock', CheckboxType::class, [
                'label' => 'Remettre les articles en stock',
                'required' => false,
                // Cochée par défaut (donnée du champ, non de l'objet : le DTO est en lecture seule).
                'data' => true,
                'help' => 'À décocher si les articles ne sont pas revenus ou ne sont plus revendables.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => RefundData::class,
            // Jeton avec état (session) : EasyAdmin ne charge pas csrf_protection_controller.js,
            // le jeton sans état « submit » (double cookie) serait refusé.
            'csrf_token_id' => 'admin_order_refund',
            'empty_data' => static fn (FormInterface $form): RefundData => new RefundData(
                $form->get('reason')->getData(),
                (bool) $form->get('restock')->getData(),
            ),
        ]);
    }
}
