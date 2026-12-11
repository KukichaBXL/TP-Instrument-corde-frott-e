<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ProfileData;
use App\Entity\User;
use App\Form\ProfileFormType;
use App\Repository\AddressRepository;
use App\Repository\OrderRepository;
use App\Service\Account\ProfileUpdater;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class AccountController extends AbstractController
{
    private const int LATEST_ORDERS = 3;

    public function __construct(
        private readonly OrderRepository $orders,
        private readonly AddressRepository $addresses,
        private readonly ProfileUpdater $profileUpdater,
    ) {
    }

    #[Route('/mon-compte', name: 'app_account', methods: ['GET'])]
    public function dashboard(#[CurrentUser] User $user): Response
    {
        return $this->render('account/dashboard.html.twig', [
            'orders' => $this->orders->findLatestByCustomer($user, self::LATEST_ORDERS),
            'defaultAddress' => $this->addresses->findDefaultByOwner($user),
        ]);
    }

    #[Route('/mon-compte/profil', name: 'app_account_profile', methods: ['GET', 'POST'])]
    public function profile(Request $request, #[CurrentUser] User $user): Response
    {
        $form = $this->createForm(ProfileFormType::class, ProfileData::formDataFor($user))->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array<string, mixed> $data */
            $data = $form->getData();
            $this->profileUpdater->update($user, ProfileData::fromFormData($data));
            $this->addFlash('success', 'Votre profil a été mis à jour.');

            return $this->redirectToRoute('app_account_profile');
        }

        return $this->render('account/profile.html.twig', [
            'form' => $form,
        ], new Response(status: $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
