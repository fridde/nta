<?php

namespace App\Controller\Admin\Tool;

use App\Entity\Box;
use App\Entity\InventoryStatusUpdate;
use App\Entity\Topic;
use App\Enums\ListType;
use App\Enums\UpdateType;
use App\Utils\Coll;
use App\Utils\PDF;
use App\Utils\RepoContainer;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bridge\Twig\Attribute\Template;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ToolController extends AbstractController
{
    public function __construct(
        private readonly RepoContainer $rc,
    )
    {
    }

    #[AdminRoute('/box-status', name: 'show_box_status')]
    #[Template('admin/tools/box_status.html.twig')]
    public function showBoxStatus(Request $request): array
    {
        $boxes = Coll::create($this->rc->getBoxRepo()->findAll());

        $dateString = $request->query->getString('date');
        if($dateString === ''){
            $date = new \DateTime();
        } else {
            $date = \DateTime::createFromFormat('!Y-m-d', $dateString);
            $date->setTime(23, 59, 59);
        }

        return [
            'boxes' => $boxes->map(fn(Box $b) => [
                'id' => $b->getFormattedId(),
                'status' => $b->getLatestStatusUpdateBefore($date)?->Type->value ?? ''
            ]),
            'selected_date' => $date->format('Y-m-d'),
        ];
    }

    #[AdminRoute('/update-box-status', name: 'update_box_status')]
    #[Template('admin/tools/update_box_status.html.twig')]
    public function batchUpdateBoxStatus(): array
    {
        return ['update_types' => UpdateType::cases()];
    }

    #[AdminRoute('/create-box-inventory', name: 'create_box_inventory')]
    #[Template('admin/tools/create_box_inventory.html.twig')]
    public function createBoxInventory(): array
    {
        $rows = [[
            'desc' => 'Gem, metall',
            'amount' => 200,
            'comment' => 'Återlämnas',
            'counted' => false
        ]];

        $topics = array_values(array_filter(
            $this->rc->getTopicRepo()->findAll(),
            fn(Topic $topic): bool => $topic->NeedsBoxes,
        ));

        return [
            'topics' => $topics,
            'rows' => $rows,
            'list_types' => ListType::cases(),
        ];
    }

    #[AdminRoute('/print-checklist', name: 'print_checklist')]
    public function printChecklist(Request $request): Response
    {
        $topicId = $request->query->getString('topic');
        $topic = $this->rc->getTopicRepo()->find($topicId);
        if (!$topic instanceof Topic) {
            return new Response('Temat finns inte.', Response::HTTP_NOT_FOUND);
        }

        $listTypeName = $request->query->getString('listType');
        $listType = null;
        foreach (ListType::cases() as $case) {
            if ($case->name === $listTypeName) {
                $listType = $case;
                break;
            }
        }
        if (!$listType instanceof ListType) {
            return new Response('Ogiltig listtyp.', Response::HTTP_BAD_REQUEST);
        }

        $inventory = $this->rc->getInventoryRepo()->getInventoryForTopic($topic);
        $dir = $this->getParameter('kernel.project_dir');
        $pdf = new PDF($dir, $this->rc->getInventoryRepo());

        return new Response($pdf->createChecklist($topic, $inventory, $listType), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf(
                'attachment; filename="checklista-%s-%s.pdf"',
                $topic->id,
                strtolower($listType->name),
            ),
        ]);
    }

    #[AdminRoute('/reorder-inventory-list', name: 'reorder_inventory_list')]
    #[Template('admin/tools/reorder_inventory_list.html.twig')]
    public function reorderInventoryList(): array
    {
        return [
            'topics' => $this->rc->getTopicRepo()->findAll(),
        ];
    }

    #[AdminRoute('/stockroom-inventory', name: 'stockroom_inventory')]
    #[Template('admin/tools/stockroom_inventory.html.twig')]
    public function stockroomInventory(): array
    {
        return [
            'inventory' => $this->rc->getInventoryRepo()->getStockroomInventory(),
        ];
    }

    #[AdminRoute('/save-stockroom-inventory', name: 'save_stockroom_inventory', options: ['methods' => ['POST']])]
    public function saveStockroomInventory(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return $this->jsonError('Ogiltig begäran.');
        }

        $updates = $payload['updates'] ?? null;
        if (!is_array($updates)) {
            return $this->jsonError('Ingen inventering angiven.');
        }

        $inventory = $this->rc->getInventoryRepo()->getStockroomInventory();
        $inventoryById = [];
        foreach ($inventory as $entry) {
            if ($entry->id !== null) {
                $inventoryById[$entry->id] = $entry;
            }
        }

        $seen = [];
        $decided = [];
        $parsedUpdates = [];
        foreach ($updates as $update) {
            if (!is_array($update)) {
                return $this->jsonError('Ogiltig inventering.');
            }

            $inventoryId = $update['inventoryId'] ?? null;
            $status = $update['status'] ?? null;
            if (
                !is_int($inventoryId)
                || !isset($inventoryById[$inventoryId])
                || isset($seen[$inventoryId])
                || !in_array($status, ['?', 'OK', 'X'], true)
            ) {
                return $this->jsonError('Ogiltig inventering.');
            }

            $seen[$inventoryId] = true;
            if ($status !== '?') {
                $decided[$inventoryId] = true;
                $parsedUpdates[] = [$inventoryById[$inventoryId], $status];
            }
        }

        $now = new \DateTime();
        $em = $this->rc->getEntityManager();
        foreach ($parsedUpdates as [$entry, $status]) {
            $statusUpdate = new InventoryStatusUpdate();
            $statusUpdate->Item = $entry->Item;
            $statusUpdate->Date = $now;
            $statusUpdate->Sufficient = $status === 'OK';
            $em->persist($statusUpdate);
        }
        $em->flush();

        $remainingInventoryIds = array_values(array_diff(array_keys($inventoryById), array_keys($decided)));

        return new JsonResponse([
            'success' => true,
            'remainingInventoryIds' => $remainingInventoryIds,
        ]);
    }

    #[AdminRoute('/save-inventory-list-order', name: 'save_inventory_list_order', options: ['methods' => ['POST']])]
    public function saveInventoryListOrder(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);
        if (!is_array($payload)) {
            return $this->jsonError('Ogiltig begäran.');
        }

        $topicId = $payload['topic'] ?? null;
        if (!is_string($topicId) || $topicId === '') {
            return $this->jsonError('Inget tema angivet.');
        }

        $topic = $this->rc->getTopicRepo()->find($topicId);
        if (!$topic instanceof Topic) {
            return $this->jsonError('Temat finns inte.');
        }

        $inventoryIds = $payload['inventoryIds'] ?? null;
        if (!is_array($inventoryIds)) {
            return $this->jsonError('Ingen ordning angiven.');
        }

        $seen = [];
        foreach ($inventoryIds as $inventoryId) {
            if (!is_int($inventoryId) || $inventoryId <= 0 || isset($seen[$inventoryId])) {
                return $this->jsonError('Ogiltig ordning.');
            }
            $seen[$inventoryId] = true;
        }

        $inventory = $this->rc->getInventoryRepo()->getInventoryForTopic($topic);
        $inventoryById = [];
        foreach ($inventory as $entry) {
            if ($entry->id !== null) {
                $inventoryById[$entry->id] = $entry;
            }
        }

        $existingIds = array_keys($inventoryById);
        $submittedIds = $inventoryIds;
        sort($existingIds);
        sort($submittedIds);

        if ($existingIds !== $submittedIds) {
            return $this->jsonError('Ordningen matchar inte inventeringslistan.');
        }

        foreach ($inventoryIds as $rank => $inventoryId) {
            $inventoryById[$inventoryId]->ListRank = $rank;
        }

        $this->rc->getEntityManager()->flush();

        return new JsonResponse(['success' => true]);
    }

    private function jsonError(string $message): JsonResponse
    {
        return new JsonResponse(['error' => $message], Response::HTTP_BAD_REQUEST);
    }

    #[Route('/admin/create-invoice')]
    public function createInvoices(): Response
    {
        $dir = $this->getParameter('kernel.project_dir');

        $pdf = new PDF($dir);

        return new Response($pdf->createInvoices(), 200, [
            'Content-Type' => 'application/pdf'
        ]);
    }

    #[Route('/admin/create-address-labels')]
    public function createAddressLabels(): Response
    {
        $dir = $this->getParameter('kernel.project_dir');

        $pdf = new PDF($dir);

        return new Response($pdf->createAddressLabels(), 200, [
            'Content-Type' => 'application/pdf'
        ]);
    }


}