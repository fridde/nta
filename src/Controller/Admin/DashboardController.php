<?php

namespace App\Controller\Admin;

use App\Entity\Booking;
use App\Entity\Box;
use App\Entity\Item;
use App\Entity\Qualification;
use App\Entity\School;
use App\Entity\Topic;
use App\Entity\User;
use App\Utils\Coll;
use App\Utils\RepoContainer;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGenerator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[AdminDashboard('/admin/', routeName: 'admin')]
class DashboardController extends AbstractDashboardController
{
    private const array MENU = [
        'tables' => [
            [BookingCrudController::class, 'Bokningar', 'book'],
            [UserCrudController::class, 'Användare', 'users'],
            [BoxCrudController::class, 'Lådor', 'boxes'],
            [TopicCrudController::class, 'Teman', 'question'],
            [SchoolCrudController::class, 'Skolor', 'school'],
            [QualificationCrudController::class, 'Kompetens', 'award'],
            [ItemCrudController::class, 'Föremål', 'flask']
        ],
        'routes' => [
            ['Lådstatus', 'box', 'admin_show_box_status'],
            ['Uppdatera lådstatus', 'truck-loading', 'admin_update_box_status'],
            ['Skriv ut checklista', 'clipboard-list', 'admin_create_box_inventory'],
            ['Sortera om inventeringslista', 'sort-amount-down', 'admin_reorder_inventory_list'],
            ['Inventera lagret', 'warehouse', 'admin_stockroom_inventory'],
        ]
    ];

    public function __construct
    (
        protected readonly RepoContainer $rc,
        protected readonly AdminUrlGenerator $routeBuilder,
    )
    {
    }


    public function index(): Response
    {
        return $this->redirect(
            $this->routeBuilder->setController(BookingCrudController::class)
            ->generateUrl()
        );
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('NTA');
    }

    public function configureMenuItems(): iterable
    {
        $extractCrud = static fn($v) => MenuItem::linkTo($v[0], $v[1], 'fas fa-' . $v[2]);
        $extractRoute = static fn($v) => MenuItem::linkToRoute($v[0], 'fas fa-' . $v[1], $v[2], $v[3] ?? []);

        return [
            MenuItem::linkToDashboard('Översikt', 'fa fa-home'),
            MenuItem::subMenu('Tabeller', 'fas fa-table')
                ->setSubItems(array_map($extractCrud, self::MENU['tables'])),
            MenuItem::subMenu('Verktyg', 'fas fa-tools')
                ->setSubItems(array_map($extractRoute, self::MENU['routes'])),
            MenuItem::subMenu('Skolsidor', 'fas fa-school')
                ->setSubItems($this->getSchoolsAsMenuItems()),

            MenuItem::section(),
        ];

    }

    public function configureCrud(): Crud
    {
        return Crud::new()
            ->showEntityActionsInlined()
            ->setPaginatorPageSize(200)
            ->setDateFormat('YYYY-MM-dd')
            ->setDateTimeFormat('YYYY-MM-dd HH:mm');
    }

    private function getSchoolsAsMenuItems(): array
    {
        $schools = Coll::create($this->rc->getSchoolRepo()->findAll());

        return $schools
            ->map(fn(School $s) => MenuItem::linkToRoute($s->Name, '', 'school_page', ['school' => $s->id]))
            ->toArray();
    }

}
