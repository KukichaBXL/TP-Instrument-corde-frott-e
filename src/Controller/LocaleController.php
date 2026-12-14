<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Locale\LocaleSubscriber;
use App\Locale\SafeRedirectPath;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Sélecteur de langue de la vitrine : pose le cookie `locale` puis revient à la page d'origine.
 */
final class LocaleController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route('/langue/{locale}', name: 'app_locale_switch', requirements: ['locale' => 'fr|en'], methods: ['POST'])]
    public function switch(Request $request, string $locale): Response
    {
        if (!$this->isCsrfTokenValid('locale_switch', (string) $request->request->get('_locale_token'))) {
            throw new AccessDeniedHttpException('Jeton CSRF invalide.');
        }

        $target = SafeRedirectPath::sanitize($request->request->get('redirect'));
        $response = null !== $target
            ? new RedirectResponse($target)
            : $this->redirectToRoute('app_home');

        $response->headers->setCookie(Cookie::create(
            name: LocaleSubscriber::COOKIE,
            value: $locale,
            expire: new \DateTimeImmutable('+1 year'),
            path: '/',
            secure: $request->isSecure(),
            httpOnly: true,
            sameSite: Cookie::SAMESITE_LAX,
        ));

        $user = $this->getUser();
        if ($user instanceof User) {
            $user->setLocale($locale);
            $this->entityManager->flush();
        }

        return $response;
    }
}
