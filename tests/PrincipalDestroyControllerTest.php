<?php

declare(strict_types=1);

namespace Tests;

use App\Controllers\App\AssetController;
use App\Controllers\App\BoardController;
use App\Controllers\App\CommercialDocController;
use App\Controllers\App\ContactController;
use App\Controllers\App\DeadlineController;
use App\Controllers\App\EventController;
use App\Controllers\App\ShoppingListController;
use App\Controllers\App\TransactionController;
use App\Controllers\App\WorkReportController;
use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpFlowException;
use App\Core\Request;
use App\Core\Session;
use App\Models\Account;
use App\Models\BoardPost;
use App\Models\Category;
use App\Models\CommercialDoc;
use App\Models\CompanyAsset;
use App\Models\Contact;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\ShoppingList;
use App\Models\TrashItem;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WorkReport;
use App\Services\Trash;

/**
 * Regressione: il referente elimina/modifica dati di un sottoutente tramite i controller reali
 * (POST destroy / bulk), senza 404 da deleteOwned(actorId) nel cestino.
 */
final class PrincipalDestroyControllerTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::start();
        }
        $_SESSION = [];
    }

    public function testEventControllerDestroyAsPrincipalOnMemberPrivateEvent(): void
    {
        [$owner, $member] = $this->pair();
        $id = Event::create([
            'user_id' => $member,
            'title' => 'Evento sottoutente',
            'start_at' => '2026-12-10 10:00:00',
            'shared_with_family' => 0,
        ]);
        $this->login($owner);

        $req = new Request('POST', '/app/avvenimenti/' . $id . '/elimina', [], [
            'vista' => 'griglia',
        ], []);
        $req->setParams(['id' => (string) $id]);

        $flow = $this->invokeDestroy(new EventController(), 'destroy', $req);
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame(302, $flow->status);
        $this->assertStringStartsWith('/app/avvenimenti?', $flow->target);
        $this->assertStringContainsString('year=2026', $flow->target);
        $this->assertStringContainsString('month=12', $flow->target);
        $this->assertNull(Event::owned($id, $member));
        $this->assertSame(1, TrashItem::countForUser($owner));
        $this->assertSame('event', TrashItem::forUser($owner)[0]['entity_type']);
    }

    public function testEventUpdateAsPrincipalOnMemberPrivateEvent(): void
    {
        [$owner, $member] = $this->pair();
        $id = Event::create([
            'user_id' => $member,
            'title' => 'Da aggiornare',
            'start_at' => '2026-12-10 10:00:00',
            'end_at' => '2026-12-10 11:00:00',
            'shared_with_family' => 0,
        ]);
        $this->login($owner);
        $req = new Request('POST', '/app/avvenimenti/' . $id, [], [
            'title' => 'Aggiornato dal referente',
            'start_at' => '2026-12-10 10:00',
            'end_at' => '2026-12-10 11:00',
            'chi' => 'io',
            'vista' => 'griglia',
        ], []);
        $req->setParams(['id' => (string) $id]);

        $flow = $this->invokeDestroy(new EventController(), 'update', $req);
        $this->assertSame('redirect', $flow->kind);
        $this->assertStringStartsWith('/app/avvenimenti', $flow->target);
        $row = Event::findAccessible($id, $owner, HouseholdAccess::ACTION_VIEW);
        $this->assertSame('Aggiornato dal referente', $row['title']);
        $this->assertSame($member, (int) $row['user_id']);
    }

    public function testDeadlineControllerDestroyAndBulkAsPrincipal(): void
    {
        [$owner, $member] = $this->pair();
        $id = Deadline::create([
            'user_id' => $member,
            'title' => 'Scadenza membro',
            'due_on' => '2026-12-20',
            'shared_with_family' => 0,
            'is_active' => 1,
            'is_completed' => 0,
        ]);
        $id2 = Deadline::create([
            'user_id' => $member,
            'title' => 'Scadenza massiva',
            'due_on' => '2026-12-21',
            'shared_with_family' => 0,
            'is_active' => 1,
            'is_completed' => 0,
        ]);
        $this->login($owner);

        $req = new Request('POST', '/app/scadenze/' . $id . '/elimina', [], [
            'to' => '/app/scadenze?stato=tutte',
        ], []);
        $req->setParams(['id' => (string) $id]);
        $flow = $this->invokeDestroy(new DeadlineController(), 'destroy', $req);
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame('/app/scadenze?stato=tutte', $flow->target);
        $this->assertNull(Deadline::owned($id, $member));

        $bulk = new Request('POST', '/app/scadenze/massive', [], [
            'azione' => 'elimina',
            'ids' => [(string) $id2],
            'to' => '/app/scadenze?chi=famiglia',
        ], []);
        $bulkFlow = $this->invokeDestroy(new DeadlineController(), 'bulk', $bulk);
        $this->assertSame('redirect', $bulkFlow->kind);
        $this->assertSame('/app/scadenze?chi=famiglia', $bulkFlow->target);
        $this->assertNull(Deadline::owned($id2, $member));
        $this->assertGreaterThanOrEqual(2, TrashItem::countForUser($owner));
    }

    public function testDeadlineBulkReopenSkipsOpenAndForbidden(): void
    {
        [$owner, $member] = $this->pair();
        $stranger = User::create([
            'name' => 'Stranger Reopen',
            'email' => 'stranger-reopen-' . uniqid('', true) . '@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        Household::ensure($stranger);
        $base = ['shared_with_family' => 0, 'is_active' => 1, 'amount' => 120];
        $past = Deadline::create($base + ['user_id' => $member, 'title' => 'Passata chiusa', 'due_on' => date('Y-m-d', strtotime('-10 days')), 'is_completed' => 1, 'alert_muted' => 1]);
        $future = Deadline::create($base + ['user_id' => $member, 'title' => 'Futura chiusa', 'due_on' => date('Y-m-d', strtotime('+10 days')), 'is_completed' => 1, 'alert_muted' => 1]);
        $open = Deadline::create($base + ['user_id' => $member, 'title' => 'Già aperta', 'due_on' => date('Y-m-d', strtotime('+5 days')), 'is_completed' => 0]);
        $foreign = Deadline::create($base + ['user_id' => $stranger, 'title' => 'Altrui', 'due_on' => date('Y-m-d', strtotime('+5 days')), 'is_completed' => 1]);
        $this->login($owner);
        $back = '/app/scadenze?stato=completate&centro_costo=Bar';
        $flow = $this->invokeDestroy(new DeadlineController(), 'bulk', new Request('POST', '/app/scadenze/massive', [], [
            'azione' => 'riapri',
            'ids' => [(string) $past, (string) $future, (string) $open, (string) $foreign],
            'to' => $back,
        ], []));
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame($back, $flow->target);
        $this->assertSame('2 scadenze riaperte. 1 saltata (già aperta). 1 saltata (senza permesso).', $_SESSION['_flash']['success'] ?? '');
        $pastRow = Deadline::find($past);
        $this->assertSame(0, (int) $pastRow['is_completed']);
        $this->assertSame(1, (int) $pastRow['prevent_auto_complete']);
        $this->assertSame(0, (int) $pastRow['alert_muted']);
        $futureRow = Deadline::find($future);
        $this->assertSame(0, (int) $futureRow['is_completed']);
        $this->assertSame(0, (int) $futureRow['prevent_auto_complete']);
        $this->assertSame(120.0, (float) $futureRow['amount']);
        $this->assertSame(0, (int) Deadline::find($open)['is_completed']);
        $this->assertSame(1, (int) Deadline::find($foreign)['is_completed']);
    }

    public function testContactControllerDestroyAsPrincipal(): void
    {
        [$owner, $member] = $this->pair();
        $id = Contact::create([
            'user_id' => $member,
            'display_as' => 'Cliente membro',
            'first_name' => 'Cliente',
            'shared_with_family' => 0,
        ]);
        $this->login($owner);
        $req = new Request('POST', '/app/rubrica/' . $id . '/elimina', [], [], []);
        $req->setParams(['id' => (string) $id]);
        $flow = $this->invokeDestroy(new ContactController(), 'destroy', $req);
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame('/app/rubrica', $flow->target);
        $this->assertNull(Contact::owned($id, $member));
        $this->assertSame(1, TrashItem::countForUser($owner));
    }

    public function testBoardControllerDestroyAsPrincipal(): void
    {
        [$owner, $member] = $this->pair();
        $id = BoardPost::create([
            'user_id' => $member,
            'title' => 'Post membro',
            'body' => 'corpo',
            'color' => '#F7E9A0',
            'shared_with_family' => 0,
            'is_hidden' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $this->login($owner);
        $req = new Request('POST', '/app/bacheca/' . $id . '/elimina', [], [], []);
        $req->setParams(['id' => (string) $id]);
        $flow = $this->invokeDestroy(new BoardController(), 'destroy', $req);
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame('/app/bacheca', $flow->target);
        $this->assertNull(BoardPost::owned($id, $member));
    }

    public function testWorkReportControllerDestroyAsPrincipal(): void
    {
        [$owner, $member] = $this->pair();
        $id = WorkReport::create([
            'user_id' => $member,
            'report_date' => '2026-12-01',
            'weather' => 'Buono',
            'job_number' => 'J-1',
            'site_description' => 'Cantiere',
            'client_name' => 'Cliente',
            'supervisor_name' => 'Member',
            'work_description' => 'Lavoro',
            'notes' => '',
            'duration_minutes' => 60,
            'personnel_json' => '[]',
            'equipment_json' => '[]',
            'materials_json' => '[]',
            'subcontractors_json' => '[]',
            'shared_with_family' => 0,
        ]);
        $this->login($owner);
        $req = new Request('POST', '/app/rapportini/' . $id . '/elimina', [], [], []);
        $req->setParams(['id' => (string) $id]);
        $flow = $this->invokeDestroy(new WorkReportController(), 'destroy', $req);
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame('/app/rapportini', $flow->target);
        $this->assertNull(WorkReport::owned($id, $member));
    }

    public function testCommercialDocControllerDestroyAsPrincipal(): void
    {
        [$owner, $member] = $this->pair();
        $hid = Household::ensure($member);
        $id = CommercialDoc::create([
            'user_id' => $member,
            'household_id' => $hid,
            'kind' => 'quote',
            'invoice_type' => '',
            'number' => 'P-PRINC-001',
            'doc_date' => '2026-12-01',
            'customer_name' => 'Cliente',
            'shared_with_family' => 0,
            'lines_json' => CommercialDoc::encodeLines([
                ['description' => 'Voce', 'unit' => 'Pz', 'qty' => 1, 'price' => 10, 'vat' => 22],
            ]),
            'currency' => 'EUR',
            'status' => 'bozza',
            'total_amount' => 10,
        ]);
        $this->login($owner);
        $req = new Request('POST', '/app/preventivi/' . $id . '/elimina', [], [], []);
        $req->setParams(['id' => (string) $id]);
        $flow = $this->invokeDestroy(new CommercialDocController(), 'destroy', $req);
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame('/app/preventivi', $flow->target);
        $this->assertNull(CommercialDoc::owned($id, $member));
    }

    public function testTransactionAndCategoryDestroyAsPrincipal(): void
    {
        [$owner, $member] = $this->pair();
        $account = Account::create([
            'user_id' => $member,
            'name' => 'Cassa membro',
            'type' => 'cash',
            'opening_balance' => 0,
        ]);
        $cat = Category::create([
            'user_id' => $member,
            'name' => 'Cat membro',
            'type' => 'expense',
            'color' => '#112233',
        ]);
        $tx = Transaction::create([
            'user_id' => $member,
            'account_id' => $account,
            'type' => 'expense',
            'amount' => 15,
            'description' => 'Spesa membro',
            'occurred_on' => '2026-12-01',
            'hide_from_family' => 1,
            'category_id' => $cat,
        ]);
        $this->login($owner);

        $req = new Request('POST', '/app/movimenti/' . $tx . '/elimina', [], [], []);
        $req->setParams(['id' => (string) $tx]);
        $flow = $this->invokeDestroy(new TransactionController(), 'destroy', $req);
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame('/app/movimenti', $flow->target);
        $this->assertNull(Transaction::owned($tx, $member));

        $catReq = new Request('POST', '/app/categorie/' . $cat . '/elimina', [], [], []);
        $catReq->setParams(['id' => (string) $cat]);
        $catFlow = $this->invokeDestroy(new TransactionController(), 'destroyCategory', $catReq);
        $this->assertSame('redirect', $catFlow->kind);
        $this->assertSame('/app/categorie', $catFlow->target);
        $this->assertNull(Category::owned($cat, $member));
    }

    public function testAssetFileDestroyAndBulkAsPrincipal(): void
    {
        [$owner, $member] = $this->pair();
        $hid = Household::ensure($member);
        $id = CompanyAsset::create([
            'user_id' => $member,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_FILE,
            'title' => 'File membro',
            'original_name' => 'x.pdf',
            'path' => '/uploads/test-member-file.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 12,
            'share_mode' => 'private',
        ]);
        $id2 = CompanyAsset::create([
            'user_id' => $member,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_FILE,
            'title' => 'File massivo',
            'original_name' => 'y.pdf',
            'path' => '/uploads/test-member-bulk.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 8,
            'share_mode' => 'private',
        ]);
        $docId = CompanyAsset::create([
            'user_id' => $member,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_DOCUMENT,
            'title' => 'Doc membro',
            'original_name' => 'd.pdf',
            'path' => '/uploads/test-member-doc.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 9,
            'share_mode' => 'private',
        ]);
        $this->login($owner);

        $req = new Request('POST', '/app/file/' . $id . '/elimina', [], [], []);
        $req->setParams(['id' => (string) $id]);
        $flow = $this->invokeDestroy(new AssetController(), 'destroyFile', $req);
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame('/app/file', $flow->target);
        $this->assertNull(CompanyAsset::owned($id, $member));

        $bulk = new Request('POST', '/app/file/massive', [], [
            'azione' => 'elimina',
            'ids' => [(string) $id2],
        ], []);
        $bulkFlow = $this->invokeDestroy(new AssetController(), 'bulkFiles', $bulk);
        $this->assertSame('redirect', $bulkFlow->kind);
        $this->assertSame('/app/file', $bulkFlow->target);
        $this->assertNull(CompanyAsset::owned($id2, $member));

        $docReq = new Request('POST', '/app/documenti/' . $docId . '/elimina', [], [], []);
        $docReq->setParams(['id' => (string) $docId]);
        $docFlow = $this->invokeDestroy(new AssetController(), 'destroyDocument', $docReq);
        $this->assertSame('redirect', $docFlow->kind);
        $this->assertSame('/app/documenti', $docFlow->target);
        $this->assertNull(CompanyAsset::owned($docId, $member));
    }

    public function testShoppingListDestroyAsPrincipal(): void
    {
        [$owner, $member] = $this->pair();
        $list = ShoppingList::ensureOpen($member);
        ShoppingList::updateById((int) $list['id'], ['shared_with_family' => 0]);
        $listId = (int) $list['id'];
        $this->login($owner);
        $req = new Request('POST', '/app/lista/' . $listId . '/elimina', [], [], []);
        $req->setParams(['id' => (string) $listId]);
        $flow = $this->invokeDestroy(new ShoppingListController(), 'destroyList', $req);
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame('/app/lista/archivio', $flow->target);
        $this->assertNull(ShoppingList::owned($listId, $member));
    }

    public function testTrashDiscardAllEntityTypesAsPrincipalDoesNot404(): void
    {
        [$owner, $member] = $this->pair();
        $hid = Household::ensure($member);

        $event = Event::create([
            'user_id' => $member,
            'title' => 'E',
            'start_at' => '2026-12-10 09:00:00',
            'shared_with_family' => 0,
        ]);
        Trash::discardEvent(Event::findOwned($event, $member), $owner);
        $this->assertNull(Event::owned($event, $member));

        $deadline = Deadline::create([
            'user_id' => $member,
            'title' => 'D',
            'due_on' => '2026-12-11',
            'shared_with_family' => 0,
            'is_active' => 1,
        ]);
        Trash::discardDeadline(Deadline::findOwned($deadline, $member), $owner);
        $this->assertNull(Deadline::owned($deadline, $member));

        $contact = Contact::create([
            'user_id' => $member,
            'display_as' => 'C',
            'shared_with_family' => 0,
        ]);
        Trash::discardContact(Contact::findOwned($contact, $member), $owner);
        $this->assertNull(Contact::owned($contact, $member));

        $account = Account::create([
            'user_id' => $member,
            'name' => 'A',
            'type' => 'cash',
            'opening_balance' => 0,
        ]);
        $tx = Transaction::create([
            'user_id' => $member,
            'account_id' => $account,
            'type' => 'expense',
            'amount' => 1,
            'description' => 'T',
            'occurred_on' => '2026-12-01',
            'hide_from_family' => 1,
        ]);
        Trash::discardTransaction(Transaction::findOwned($tx, $member), $owner);
        $this->assertNull(Transaction::owned($tx, $member));

        $wr = WorkReport::create([
            'user_id' => $member,
            'report_date' => '2026-12-01',
            'weather' => '',
            'job_number' => '',
            'site_description' => '',
            'client_name' => 'WR',
            'supervisor_name' => '',
            'work_description' => 'x',
            'notes' => '',
            'duration_minutes' => 0,
            'personnel_json' => '[]',
            'equipment_json' => '[]',
            'materials_json' => '[]',
            'subcontractors_json' => '[]',
            'shared_with_family' => 0,
        ]);
        Trash::discardWorkReport(WorkReport::findOwned($wr, $member), $owner);
        $this->assertNull(WorkReport::owned($wr, $member));

        $doc = CommercialDoc::create([
            'user_id' => $member,
            'household_id' => $hid,
            'kind' => 'quote',
            'invoice_type' => '',
            'number' => 'X-1',
            'doc_date' => '2026-12-01',
            'customer_name' => 'C',
            'shared_with_family' => 0,
            'lines_json' => CommercialDoc::encodeLines([
                ['description' => 'V', 'unit' => 'Pz', 'qty' => 1, 'price' => 1, 'vat' => 0],
            ]),
            'currency' => 'EUR',
            'status' => 'bozza',
            'total_amount' => 1,
        ]);
        Trash::discardCommercialDoc(CommercialDoc::findOwned($doc, $member), $owner);
        $this->assertNull(CommercialDoc::owned($doc, $member));

        $post = BoardPost::create([
            'user_id' => $member,
            'title' => 'P',
            'body' => 'b',
            'color' => '#F7E9A0',
            'shared_with_family' => 0,
            'is_hidden' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        Trash::discardBoardPost(BoardPost::findOwned($post, $member), $owner);
        $this->assertNull(BoardPost::owned($post, $member));

        $file = CompanyAsset::create([
            'user_id' => $member,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_FILE,
            'title' => 'F',
            'original_name' => 'f.pdf',
            'path' => '/uploads/f.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 1,
            'share_mode' => 'private',
        ]);
        Trash::discardCompanyAsset(CompanyAsset::findOwned($file, $member), $owner);
        $this->assertNull(CompanyAsset::owned($file, $member));

        $this->assertSame(8, TrashItem::countForUser($owner));
    }

    public function testReproduceBugDeleteOwnedWithActorStillFails(): void
    {
        [$owner, $member] = $this->pair();
        $id = Event::create([
            'user_id' => $member,
            'title' => 'Prova 404',
            'start_at' => '2026-12-10 10:00:00',
            'shared_with_family' => 0,
        ]);
        try {
            Event::deleteOwned($id, $owner);
            $this->fail('deleteOwned col referente deve ancora fallire (scope user_id)');
        } catch (HttpFlowException $e) {
            $this->assertSame('abort', $e->kind);
            $this->assertSame(404, $e->status);
        }
        $this->assertNotNull(Event::owned($id, $member));
    }

    private function invokeDestroy(object $controller, string $method, Request $request): HttpFlowException
    {
        try {
            $controller->{$method}($request);
            $this->fail($method . ' doveva terminare con redirect/abort');
        } catch (HttpFlowException $e) {
            return $e;
        }
    }

    private function login(int $userId): void
    {
        $user = User::find($userId);
        $this->assertNotNull($user);
        Auth::loginUser($user);
        $this->assertSame($userId, Auth::userId());
    }

    /** @return array{0:int,1:int} */
    private function pair(): array
    {
        $owner = User::create([
            'name' => 'Owner Destroy',
            'email' => 'owner-destroy-' . uniqid('', true) . '@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $member = User::create([
            'name' => 'Member Destroy',
            'email' => 'member-destroy-' . uniqid('', true) . '@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        Household::ensure($owner);
        Household::ensure($member);
        $memberUser = User::find($member);
        $this->assertNotNull($memberUser);
        $invite = Household::invite($owner, (string) $memberUser['email']);
        Household::acceptToken($member, $invite['token']);

        return [$owner, $member];
    }
}
