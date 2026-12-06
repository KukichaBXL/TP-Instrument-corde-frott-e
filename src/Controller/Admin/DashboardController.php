<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Assets;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\Font;
use EasyCorp\Bundle\EasyAdminBundle\Config\Option\GrayScale;
use EasyCorp\Bundle\EasyAdminBundle\Config\Theme;
use EasyCorp\Bundle\EasyAdminBundle\Config\UserMenu;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
#[IsGranted('ROLE_ADMIN')]
class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly AdminUrlGenerator $adminUrlGenerator,
        #[Autowire('%app.brand_name%')]
        private readonly string $brandName,
    ) {
    }

    public function index(): Response
    {
        $url = $this->adminUrlGenerator
            ->setController(OrderCrudController::class)
            ->generateUrl();

        return new RedirectResponse($url);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle(\sprintf('%s<small>Administration</small>', htmlspecialchars($this->brandName, \ENT_QUOTES)))
            ->setFaviconPath('images/favicon.svg')
            // Police du système : un nom de police en chaîne ferait charger Bunny Fonts (CDN externe).
            ->setTheme(
                Theme::new()
                    ->primaryColor('#1a1917', '#e8e2d6')
                    ->grays(GrayScale::STONE)
                    ->radius('none')
                    ->font(Font::System),
            );
    }

    public function configureAssets(): Assets
    {
        return Assets::new()
            ->addCssFile('styles/fonts.css')
            ->addCssFile('styles/admin.css');
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkTo(OrderCrudController::class, 'Commandes', 'fas fa-receipt');
        yield MenuItem::linkTo(ProductCrudController::class, 'Produits', 'fas fa-music');
        yield MenuItem::linkTo(UserCrudController::class, 'Utilisateurs', 'fas fa-users');
        yield MenuItem::section();
        yield MenuItem::linkToRoute('Retour à la boutique', 'fas fa-arrow-left', 'app_home');
    }

    public function configureUserMenu(UserInterface $user): UserMenu
    {
        // La déconnexion se fait depuis la boutique (formulaire POST protégé par CSRF).
        return parent::configureUserMenu($user)->disableLogoutLink();
    }
}
