<?php

declare(strict_types=1);

namespace App\Locale;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Applique la langue choisie par le visiteur (cookie `locale`, liste blanche) à la requête.
 *
 * La priorité 20 est supérieure à celle de `LocaleListener` (16) et de `LocaleAwareListener` (15) : la
 * locale de la requête est donc posée avant que le traducteur et Twig ne la lisent. Le back-office
 * (`/admin`) reste toujours en français, quel que soit le cookie.
 */
final class LocaleSubscriber
{
    public const string COOKIE = 'locale';

    /** Langues proposées par la vitrine ; la première est la langue par défaut. */
    public const array SUPPORTED = ['fr', 'en'];

    public const string DEFAULT = 'fr';

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 20)]
    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $path = $request->getPathInfo();

        if ('/admin' === $path || str_starts_with($path, '/admin/')) {
            $request->setLocale(self::DEFAULT);

            return;
        }

        $cookie = $request->cookies->get(self::COOKIE);
        $request->setLocale(\is_string($cookie) && \in_array($cookie, self::SUPPORTED, true) ? $cookie : self::DEFAULT);
    }
}
