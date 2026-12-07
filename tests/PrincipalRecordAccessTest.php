<?php

declare(strict_types=1);

namespace Tests;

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
use App\Models\Transaction;
use App\Models\User;
use App\Models\WorkReport;

/**
 * Matrice permessi: referente (owner) vs sottoutente vs altro account.
 * Per ogni entità: owner OK su voce del sottoutente; sottoutente negato su altrui;
 * utente di altro household negato.
 */
final class PrincipalRecordAccessTest extends DatabaseTestCase
{
    public function testHelperPrincipalAndRecordGates(): void
    {
        [$owner, $member, $stranger] = $this->triangle();

        $this->assertTrue(HouseholdAccess::isPrincipalOf($owner, $member));
        $this->assertFalse(HouseholdAccess::isPrincipalOf($member, $owner));
        $this->assertFalse(HouseholdAccess::isPrincipalOf($stranger, $member));

        $this->assertTrue(HouseholdAccess::canEditRecord($owner, $member, 'events', false));
        $this->assertTrue(HouseholdAccess::canViewRecord($owner, $member, 'events', false));
        $this->assertFalse(HouseholdAccess::canEditRecord($member, $owner, 'events', false));
        $this->assertTrue(HouseholdAccess::canEditRecord($member, $owner, 'events', true));
        $this->assertFalse(HouseholdAccess::canViewRecord($stranger, $member, 'events', true));
        $this->assertFalse(HouseholdAccess::canEditRecord($stranger, $member, 'events', true));
    }

    public function testEventsPrincipalManagesMemberPrivate(): void
    {
        [$owner, $member, $stranger] = $this->triangle();
        $id = Event::create([
            'user_id' => $member,
            'title' => 'Privato membro',
            'start_at' => '2026-12-10 09:00:00',
            'shared_with_family' => 0,
        ]);
        Event::create([
            'user_id' => $member,
            'title' => 'Condiviso membro',
            'start_at' => '2026-12-11 09:00:00',
            'shared_with_family' => 1,
        ]);

        $titles = array_column(
            Event::inRange(Household::memberIds($owner), '2026-12-01 00:00:00', '2026-12-31 23:59:59', $owner),
            'title'
        );
        $this->assertContains('Privato membro', $titles);
        $this->assertContains('Condiviso membro', $titles);

        $memberTitles = array_column(
            Event::inRange(Household::memberIds($member), '2026-12-01 00:00:00', '2026-12-31 23:59:59', $member),
            'title'
        );
        $this->assertContains('Privato membro', $memberTitles);

        $row = Event::findAccessible($id, $owner, HouseholdAccess::ACTION_EDIT);
        $this->assertSame('Privato membro', $row['title']);
        Event::updateById($id, ['title' => 'Aggiornato owner']);
        $this->assertSame('Aggiornato owner', Event::findAccessible($id, $owner, HouseholdAccess::ACTION_VIEW)['title']);

        $this->assertFalse(HouseholdAccess::canEditRecord($member, $owner, 'events', false));
        $this->assertFalse(HouseholdAccess::canViewRecord($stranger, $member, 'events', false));
        $this->assertFalse(HouseholdAccess::canEditRecord($stranger, $member, 'events', true));
    }

    public function testDeadlinesPrincipalManagesMemberPrivate(): void
    {
        [$owner, $member, $stranger] = $this->triangle();
        $id = Deadline::create([
            'user_id' => $member,
            'title' => 'Scadenza privata',
            'due_on' => '2026-12-20',
            'shared_with_family' => 0,
            'is_active' => 1,
            'is_completed' => 0,
        ]);
        $row = Deadline::findAccessible($id, $owner, HouseholdAccess::ACTION_EDIT);
        $this->assertSame('Scadenza privata', $row['title']);
        Deadline::updateById($id, ['title' => 'Scadenza owner']);
        $this->assertSame('Scadenza owner', Deadline::findAccessible($id, $owner)['title']);

        $this->assertFalse(HouseholdAccess::canEditRecord($member, $owner, 'deadlines', false));
        $this->assertFalse(HouseholdAccess::canViewRecord($stranger, $member, 'deadlines', false));
        $listed = Deadline::listed(Household::memberIds($owner), $owner);
        $this->assertContains('Scadenza owner', array_column($listed, 'title'));
    }

    public function testContactsPrincipalManagesMemberPrivate(): void
    {
        [$owner, $member, $stranger] = $this->triangle();
        $id = Contact::create([
            'user_id' => $member,
            'display_as' => 'Cliente privato',
            'first_name' => 'Cliente',
            'shared_with_family' => 0,
        ]);
        $visible = Contact::visibleTo($id, $owner);
        $this->assertNotNull($visible);
        $this->assertTrue(Contact::mayEdit($visible, $owner));
        $this->assertNotNull(Contact::visibleTo($id, $member));
        $this->assertNull(Contact::visibleTo($id, $stranger));
        $this->assertFalse(Contact::mayEdit($visible, $stranger));
        Contact::findManageable($id, $owner, 'contacts');
    }

    public function testBoardPrincipalManagesMemberPrivate(): void
    {
        [$owner, $member, $stranger] = $this->triangle();
        $id = BoardPost::create([
            'user_id' => $member,
            'title' => 'Post privato',
            'body' => 'Nota',
            'color' => '#F7E9A0',
            'shared_with_family' => 0,
            'is_hidden' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $this->assertNotNull(BoardPost::visibleTo($id, $owner));
        BoardPost::findManageable($id, $owner, 'board');
        $this->assertNull(BoardPost::visibleTo($id, $stranger));
        $this->assertFalse(HouseholdAccess::canEditRecord($stranger, $member, 'board', false));

        $ownerPost = BoardPost::create([
            'user_id' => $owner,
            'title' => 'Post owner privato',
            'body' => 'x',
            'color' => '#F7E9A0',
            'shared_with_family' => 0,
            'is_hidden' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $this->assertNull(BoardPost::visibleTo($ownerPost, $member));
        $this->assertFalse(HouseholdAccess::canEditRecord($member, $owner, 'board', false));
    }

    public function testWorkReportsPrincipalManagesMemberPrivate(): void
    {
        [$owner, $member, $stranger] = $this->triangle();
        $id = WorkReport::create([
            'user_id' => $member,
            'report_date' => '2026-12-01',
            'weather' => 'Buono',
            'job_number' => 'CO-9',
            'site_description' => 'Cantiere',
            'client_name' => 'Cliente',
            'supervisor_name' => 'Member',
            'work_description' => 'Lavoro privato',
            'notes' => '',
            'duration_minutes' => 60,
            'personnel_json' => '[]',
            'equipment_json' => '[]',
            'materials_json' => '[]',
            'subcontractors_json' => '[]',
            'shared_with_family' => 0,
        ]);
        $row = WorkReport::findVisible($id, $owner, Household::memberIds($owner));
        $this->assertSame('Lavoro privato', $row['work_description']);
        WorkReport::findManageable($id, $owner, 'work_reports');
        $this->assertFalse(HouseholdAccess::canViewRecord($stranger, $member, 'work_reports', false));
        $this->assertFalse(HouseholdAccess::canEditRecord($stranger, $member, 'work_reports', false));
    }

    public function testCommercialDocsPrincipalManagesMemberPrivate(): void
    {
        [$owner, $member, $stranger] = $this->triangle();
        $hid = Household::ensure($member);
        $id = CommercialDoc::create([
            'user_id' => $member,
            'household_id' => $hid,
            'kind' => 'quote',
            'invoice_type' => '',
            'number' => 'P-001',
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
        $row = CommercialDoc::findAccessible($id, $owner, 'quotes', HouseholdAccess::ACTION_EDIT);
        $this->assertSame('P-001', $row['number']);
        CommercialDoc::findAccessible($id, $member, 'quotes', HouseholdAccess::ACTION_VIEW);
        $this->assertTrue(HouseholdAccess::canEditRecord($owner, $member, 'quotes', false));
        $this->assertFalse(HouseholdAccess::canEditRecord($member, $owner, 'quotes', false));
        $this->assertFalse(HouseholdAccess::canViewRecord($stranger, $member, 'quotes', false));
        $listed = CommercialDoc::listed('quote', Household::memberIds($owner), $owner);
        $this->assertContains('P-001', array_column($listed, 'number'));
    }

    public function testCompanyAssetsPrincipalManagesMemberPrivate(): void
    {
        [$owner, $member, $stranger] = $this->triangle();
        $hid = Household::ensure($member);
        $id = CompanyAsset::create([
            'user_id' => $member,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_FILE,
            'title' => 'File privato',
            'original_name' => 'doc.pdf',
            'path' => '/uploads/test-private.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 10,
            'share_mode' => 'private',
        ]);
        $this->assertNotNull(CompanyAsset::visibleTo($id, $owner));
        CompanyAsset::findManageableAsset($id, $owner);
        $this->assertNull(CompanyAsset::visibleTo($id, $stranger));
        $this->assertFalse(HouseholdAccess::canEditAsset($stranger, [
            'id' => $id,
            'user_id' => $member,
            'kind' => CompanyAsset::KIND_FILE,
            'share_mode' => 'private',
        ]));

        $ownerFile = CompanyAsset::create([
            'user_id' => $owner,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_FILE,
            'title' => 'File owner',
            'original_name' => 'o.pdf',
            'path' => '/uploads/test-owner.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 10,
            'share_mode' => 'private',
        ]);
        $this->assertNull(CompanyAsset::visibleTo($ownerFile, $member));
        $this->assertFalse(HouseholdAccess::canEditAsset($member, [
            'id' => $ownerFile,
            'user_id' => $owner,
            'kind' => CompanyAsset::KIND_FILE,
            'share_mode' => 'private',
        ]));
    }

    public function testTransactionsAndCategoriesPrincipalManagesMember(): void
    {
        [$owner, $member, $stranger] = $this->triangle();
        $memberAccount = Account::create([
            'user_id' => $member,
            'name' => 'Contanti membro',
            'type' => 'cash',
            'opening_balance' => 0,
        ]);
        $ownerAccount = Account::create([
            'user_id' => $owner,
            'name' => 'Contanti owner',
            'type' => 'cash',
            'opening_balance' => 0,
        ]);
        $catId = Category::create([
            'user_id' => $member,
            'name' => 'Cat membro',
            'type' => 'expense',
            'color' => '#112233',
        ]);
        $txId = Transaction::create([
            'user_id' => $member,
            'account_id' => $memberAccount,
            'type' => 'expense',
            'amount' => 12.5,
            'description' => 'Spesa privata',
            'occurred_on' => '2026-12-01',
            'hide_from_family' => 1,
            'category_id' => $catId,
        ]);

        $listed = Transaction::filtered(Household::memberIds($owner), [], 50, $owner);
        $this->assertContains('Spesa privata', array_column($listed, 'description'));

        Transaction::findManageable($txId, $owner, 'transactions');
        Category::findManageable($catId, $owner, null);
        $this->assertFalse(HouseholdAccess::canEditRecord($stranger, $member, 'transactions', false));
        $this->assertFalse(HouseholdAccess::isPrincipalOf($stranger, $member));

        $ownerTx = Transaction::create([
            'user_id' => $owner,
            'account_id' => $ownerAccount,
            'type' => 'expense',
            'amount' => 1,
            'description' => 'Spesa owner',
            'occurred_on' => '2026-12-02',
            'hide_from_family' => 1,
        ]);
        $this->assertFalse(HouseholdAccess::canEditRecord($member, $owner, 'transactions', false));
        $hiddenFromMember = Transaction::filtered(Household::memberIds($member), [], 50, $member);
        $this->assertNotContains('Spesa owner', array_column($hiddenFromMember, 'description'));
    }

    public function testShoppingListPrincipalManagesMember(): void
    {
        [$owner, $member, $stranger] = $this->triangle();
        $list = ShoppingList::ensureOpen($member);
        ShoppingList::updateById((int) $list['id'], ['shared_with_family' => 0]);
        $itemId = ShoppingList::addItem((int) $list['id'], $member, 'Latte');

        ShoppingList::findManageable((int) $list['id'], $owner, null);
        $this->assertTrue(ShoppingList::viewerMayToggle($itemId, $owner));
        ShoppingList::itemOwned($itemId, $owner);

        $this->assertFalse(HouseholdAccess::canEditRecord($stranger, $member, null, false));
        $this->assertFalse(ShoppingList::viewerMayToggle($itemId, $stranger));
    }

    public function testWarehouseAndShiftsRemainHouseholdScopedForPrincipal(): void
    {
        [$owner, $member, $stranger] = $this->triangle();
        $this->assertTrue(HouseholdAccess::can($owner, 'warehouse', HouseholdAccess::ACTION_EDIT));
        $this->assertTrue(HouseholdAccess::can($owner, 'shifts', HouseholdAccess::ACTION_EDIT));
        $this->assertSame(Household::ensure($owner), Household::ensure($member));
        $this->assertNotSame(Household::ensure($owner), Household::ensure($stranger));
    }

    /**
     * @return array{0:int,1:int,2:int}
     */
    private function triangle(): array
    {
        $owner = $this->user('Owner', 'owner-access@example.test');
        $member = $this->user('Member', 'member-access@example.test');
        $stranger = $this->user('Stranger', 'stranger-access@example.test');
        Household::ensure($owner);
        Household::ensure($member);
        Household::ensure($stranger);
        $invite = Household::invite($owner, 'member-access@example.test');
        Household::acceptToken($member, $invite['token']);

        return [$owner, $member, $stranger];
    }

    private function user(string $name, string $email): int
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
    }
}
