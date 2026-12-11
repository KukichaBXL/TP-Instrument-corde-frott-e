<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Address;
use App\Entity\User;
use App\Exception\AddressBookException;
use App\Form\AddressFormType;
use App\Repository\AddressRepository;
use App\Security\Voter\AddressVoter;
use App\Service\AddressBook;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class AddressController extends AbstractController
{
    /** Seule valeur acceptée pour `?retour=` : jamais une URL fournie par le client. */
    private const string RETURN_CHECKOUT = 'commande';

    public function __construct(
        private readonly AddressRepository $addresses,
        private readonly AddressBook $addressBook,
    ) {
    }

    #[Route('/mon-compte/adresses', name: 'app_account_addresses', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('account/addresses.html.twig', [
            'addresses' => $this->addresses->findByOwner($user),
            'maxAddresses' => AddressBook::MAX_ADDRESSES,
        ]);
    }

    #[Route('/mon-compte/adresses/nouvelle', name: 'app_account_address_new', methods: ['GET', 'POST'])]
    public function new(Request $request, #[CurrentUser] User $user): Response
    {
        $backToCheckout = self::RETURN_CHECKOUT === $request->query->get('retour');

        $address = (new Address($user))
            ->setFirstName($user->getFirstName())
            ->setLastName($user->getLastName())
            ->setPhone($user->getPhone());
        $form = $this->createForm(AddressFormType::class, $address)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->addressBook->add($user, $address);
            } catch (AddressBookException $exception) {
                $this->addFlash('warning', $exception->getMessage());

                return $this->redirectToRoute('app_account_addresses');
            }

            $this->addFlash('success', 'Adresse enregistrée.');

            return $backToCheckout ? $this->redirectToRoute('app_checkout') : $this->redirectToRoute('app_account_addresses');
        }

        return $this->render('account/address_form.html.twig', [
            'form' => $form,
            'title' => 'Nouvelle adresse',
            'backToCheckout' => $backToCheckout,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/mon-compte/adresses/{id}/modifier', name: 'app_account_address_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    #[IsGranted(AddressVoter::EDIT, 'address')]
    public function edit(Request $request, #[MapEntity(id: 'id')] Address $address): Response
    {
        $form = $this->createForm(AddressFormType::class, $address)->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->addressBook->save($address);
            $this->addFlash('success', 'Adresse mise à jour.');

            return $this->redirectToRoute('app_account_addresses');
        }

        return $this->render('account/address_form.html.twig', [
            'form' => $form,
            'title' => "Modifier l'adresse",
            'backToCheckout' => false,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    #[Route('/mon-compte/adresses/{id}/supprimer', name: 'app_account_address_delete', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(AddressVoter::DELETE, 'address')]
    #[IsCsrfTokenValid(new Expression('"address_delete_" ~ args["address"].getId()'), tokenKey: '_token')]
    public function delete(#[MapEntity(id: 'id')] Address $address): Response
    {
        $this->addressBook->remove($address);
        $this->addFlash('success', 'Adresse supprimée.');

        return $this->redirectToRoute('app_account_addresses');
    }

    #[Route('/mon-compte/adresses/{id}/par-defaut', name: 'app_account_address_default', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(AddressVoter::EDIT, 'address')]
    #[IsCsrfTokenValid(new Expression('"address_default_" ~ args["address"].getId()'), tokenKey: '_token')]
    public function setDefault(#[MapEntity(id: 'id')] Address $address): Response
    {
        $this->addressBook->setDefault($address);
        $this->addFlash('success', 'Adresse par défaut mise à jour.');

        return $this->redirectToRoute('app_account_addresses');
    }
}
