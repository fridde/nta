<?php

namespace App\Controller\Admin;

use App\Entity\Item;
use App\Utils\RepoContainer;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextEditorField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class ItemCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly RepoContainer $rc,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Item::class;
    }


    public function configureFields(string $pageName): iterable
    {
        $inventoryRepository = $this->rc->getInventoryRepo();

        return [
            IdField::new('id')->formatValue(
                static fn(?string $value): string => mb_strtoupper((string)$value)
            )->setDisabled(CRUD::PAGE_EDIT === $pageName),
            TextField::new('Placement'),
            TextField::new('DetailedLabel'),
            TextField::new('SimpleLabel'),
//            ArrayField::new('StaffInfo'),
            TextField::new('UserInfo'),
//            ArrayField::new('OrderInfo'),
            TextField::new('boxTopics')
                ->onlyOnIndex()
                ->setVirtual(true)
                ->setSortable(false)
                ->setValue('')
                ->formatValue(static function (?string $value, ?Item $item = null) use ($inventoryRepository): string {
                    if ($item === null) {
                        return '';
                    }

                    return implode('-', array_map(
                        static fn(string $topicId): string => mb_strtoupper($topicId),
                        $inventoryRepository->getBoxTopicIdsForItem($item),
                    ));
                }),
        ];
    }

}
