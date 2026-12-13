<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Address;
use App\Entity\User;
use App\Repository\AddressRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * Choix de l'adresse de livraison au checkout. Les choix sont limités aux adresses du client :
 * un identifiant forgé n'en fait pas partie et rend le formulaire invalide.
 *
 * @extends AbstractType<array{address: ?Address}>
 */
final class CheckoutFormType extends AbstractType
{
    public function __construct(private readonly AddressRepository $addresses)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var User $customer */
        $customer = $options['customer'];

        $builder->add('address', EntityType::class, [
            'class' => Address::class,
            'query_builder' => fn (): \Doctrine\ORM\QueryBuilder => $this->addresses->createOwnedByQueryBuilder($customer),
            'choice_label' => static fn (Address $address): string => $address->getLabel() ?? $address->getLine1(),
            'expanded' => true,
            'multiple' => false,
            'label' => 'Adresse de livraison',
            'invalid_message' => "Cette adresse de livraison n'est pas valide.",
            'constraints' => [new NotNull(message: 'Veuillez choisir une adresse de livraison.')],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('customer');
        $resolver->setAllowedTypes('customer', User::class);
    }
}
