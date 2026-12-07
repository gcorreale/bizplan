<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Contact;
use App\Models\Deadline;
use App\Models\Event;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\HouseholdPerson;
use App\Models\HouseholdRole;
use App\Models\User;
use App\Services\EverythingSearch;

final class EverythingSearchTest extends DatabaseTestCase
{
    public function testTokensFoldAccentsAndSplitWords(): void
    {
        $this->assertSame(['mario', 'rossi'], EverythingSearch::tokens('  Mario   Rossi '));
        $this->assertSame(['citta'], EverythingSearch::tokens('Città'));
        $this->assertSame(['perche'], EverythingSearch::tokens('PERCHÉ'));
        $this->assertSame([], EverythingSearch::tokens('   '));
    }

    public function testLikeEscapeAndFoldExpr(): void
    {
        $this->assertSame('100\\%\\_ok', EverythingSearch::escapeLike('100%_ok'));
        $this->assertSame('%100\\%\\_ok%', EverythingSearch::likePattern(EverythingSearch::fold('100%_ok')));
        $this->assertStringContainsString('fold_ci(', EverythingSearch::foldExpr('c.title'));
        $params = [];
        $this->assertStringContainsString("LIKE ? ESCAPE '\\'", EverythingSearch::andLikeSql(
            ['c.title'],
            ['test'],
            $params
        ));
        $this->assertSame(['%test%'], $params);
    }

    public function testHighlightWrapsMatches(): void
    {
        $html = EverythingSearch::highlight('Pagamento società Alfa', ['societa']);
        $this->assertStringContainsString('<mark class="search-hit">società</mark>', $html);
        $this->assertStringNotContainsString('<script', EverythingSearch::highlight('<b>x</b>', ['x']));
    }

    public function testSearchFindsOwnedEntitiesAndRespectsAccentAndAnd(): void
    {
        $uid = $this->user('Ada', 'ada-search@example.test');
        Household::ensure($uid);

        Contact::create([
            'user_id' => $uid,
            'display_as' => 'Società Alfa Roma',
            'company' => 'Società Alfa',
            'email' => 'alfa@example.test',
            'shared_with_family' => 0,
        ]);
        Contact::create([
            'user_id' => $uid,
            'display_as' => 'Beta Solo',
            'shared_with_family' => 0,
        ]);
        Deadline::create([
            'user_id' => $uid,
            'title' => 'IVA trimestrale',
            'due_on' => date('Y-m-d', strtotime('+10 days')),
            'shared_with_family' => 1,
            'is_active' => 1,
        ]);
        Event::create([
            'user_id' => $uid,
            'title' => 'Riunione società',
            'description' => 'Punto Alfa',
            'start_at' => date('Y-m-d H:i:s', strtotime('+2 days')),
            'end_at' => date('Y-m-d H:i:s', strtotime('+2 days +1 hour')),
            'shared_with_family' => 1,
        ]);

        $user = User::find($uid);
        $result = EverythingSearch::search($uid, $user, 'societa alfa');
        $this->assertGreaterThanOrEqual(1, $result['total']);
        $this->assertArrayHasKey('contacts', $result['counts']);
        $titles = array_column($result['items'], 'title');
        $this->assertTrue(
            (bool) array_filter($titles, static fn (string $t): bool => str_contains(mb_strtolower($t), 'alfa')),
            'expected contact matching both words'
        );
        $this->assertFalse(
            (bool) array_filter($titles, static fn (string $t): bool => $t === 'Beta Solo')
        );

        $deadlines = EverythingSearch::search($uid, $user, 'iva', 'deadlines');
        $this->assertSame(1, $deadlines['total']);
        $this->assertSame('deadlines', $deadlines['items'][0]['type']);
        $this->assertStringContainsString('/app/scadenze/', $deadlines['items'][0]['url']);
        $this->assertStringContainsString('search-hit', $deadlines['items'][0]['excerpt_html']);
    }

    public function testSearchIsolatesUsersAndHonoursRolePermissions(): void
    {
        $owner = $this->user('Ada', 'ada-iso@example.test');
        $guest = $this->user('Bea', 'bea-iso@example.test');
        $stranger = $this->user('Cia', 'cia-iso@example.test');
        Household::ensure($owner);
        Household::ensure($guest);
        Household::ensure($stranger);
        $invite = Household::invite($owner, 'bea-iso@example.test');
        Household::acceptToken($guest, $invite['token']);
        HouseholdPerson::syncFromMembers($owner);

        Contact::create([
            'user_id' => $owner,
            'display_as' => 'Segreto Owner',
            'notes' => 'codice zebra-owner',
            'shared_with_family' => 0,
        ]);
        Contact::create([
            'user_id' => $owner,
            'display_as' => 'Condiviso Zebra',
            'notes' => 'codice zebra-shared',
            'shared_with_family' => 1,
        ]);
        Contact::create([
            'user_id' => $stranger,
            'display_as' => 'Zebra Straniero',
            'shared_with_family' => 1,
        ]);

        $hid = Household::ensure($owner);
        HouseholdRole::ensureDefaults($hid);
        $collab = null;
        foreach (HouseholdRole::listed($hid) as $role) {
            if (($role['code'] ?? '') === 'collaboratore') {
                $collab = $role;
                break;
            }
        }
        $this->assertNotNull($collab);
        $perms = HouseholdAccess::defaultPermissions(true);
        $perms['contacts'] = ['view' => false, 'edit' => false];
        $perms['warehouse'] = ['view' => false, 'edit' => false];
        HouseholdRole::updateRole((int) $collab['id'], $hid, [
            'name' => (string) $collab['name'],
            'code' => (string) $collab['code'],
            'description' => '',
            'is_active' => 1,
            'sort_order' => (int) $collab['sort_order'],
            'permissions' => $perms,
        ]);

        $guestUser = User::find($guest);
        $guestResult = EverythingSearch::search($guest, $guestUser, 'zebra');
        $guestTitles = array_column($guestResult['items'], 'title');
        $this->assertNotContains('Segreto Owner', $guestTitles);
        $this->assertNotContains('Zebra Straniero', $guestTitles);
        // Senza permesso view sui contatti condivisi: solo i propri (nessuno con zebra).
        $this->assertNotContains('Condiviso Zebra', $guestTitles);

        $strangerUser = User::find($stranger);
        $strangerResult = EverythingSearch::search($stranger, $strangerUser, 'zebra');
        $strangerTitles = array_column($strangerResult['items'], 'title');
        $this->assertContains('Zebra Straniero', $strangerTitles);
        $this->assertNotContains('Condiviso Zebra', $strangerTitles);
        $this->assertNotContains('Segreto Owner', $strangerTitles);

        $ownerUser = User::find($owner);
        $ownerResult = EverythingSearch::search($owner, $ownerUser, 'zebra');
        $ownerTitles = array_column($ownerResult['items'], 'title');
        $this->assertContains('Segreto Owner', $ownerTitles);
        $this->assertContains('Condiviso Zebra', $ownerTitles);
        $this->assertNotContains('Zebra Straniero', $ownerTitles);
    }

    public function testDisabledModuleIsSkipped(): void
    {
        $uid = $this->user('Ada', 'ada-mod@example.test');
        Household::ensure($uid);
        Deadline::create([
            'user_id' => $uid,
            'title' => 'Bolletta gas',
            'due_on' => date('Y-m-d', strtotime('+3 days')),
            'shared_with_family' => 0,
            'is_active' => 1,
        ]);
        $modules = [];
        foreach (array_keys(app_modules()) as $key) {
            $modules[$key] = $key !== 'deadlines';
        }
        User::updateById($uid, ['modules_json' => json_encode($modules, JSON_UNESCAPED_UNICODE)]);
        $user = User::find($uid);
        $this->assertFalse(module_enabled($user, 'deadlines'));

        $result = EverythingSearch::search($uid, $user, 'bolletta');
        $this->assertArrayNotHasKey('deadlines', $result['counts']);
        $this->assertSame(0, $result['total']);
    }

    public function testDashboardEverythingMarkupIsCspSafe(): void
    {
        $view = (string) file_get_contents(dirname(__DIR__) . '/views/app/dashboard.php');
        $this->assertStringContainsString('biz-hero-actions', $view);
        $this->assertMatchesRegularExpression(
            '/biz-hero-actions[\s\S]*is-board[\s\S]*Nuovo Post-it[\s\S]*data-everything-search[\s\S]*Everything/',
            $view
        );
        $this->assertDoesNotMatchRegularExpression(
            '/biz-hero-actions[\s\S]*data-everything-search[\s\S]*Nuovo rapportino/',
            $view
        );
        $this->assertSame(1, substr_count($view, 'data-everything-search'));
        $this->assertSame(1, substr_count($view, 'id="biz-everything-panel"'));
        $this->assertStringContainsString('action="/app/cerca"', $view);
        $this->assertStringContainsString('biz-everything-submit', $view);
        $this->assertStringContainsString('>Cerca</span>', $view);
        $this->assertStringNotContainsString('onclick=', $view);
        $this->assertStringNotContainsString('<script>', $view);

        $js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js');
        $this->assertStringContainsString('initEverythingSearch', $js);
        $this->assertStringContainsString('data-everything-toggle', $js);
        $this->assertStringContainsString("event.key === 'Escape'", $js);
        $this->assertSame(1, substr_count($js, 'function initEverythingSearch'));

        $routes = (string) file_get_contents(dirname(__DIR__) . '/routes/web.php');
        $this->assertStringContainsString("'/cerca'", $routes);
        $this->assertStringContainsString('SearchController', $routes);

        $searchView = (string) file_get_contents(dirname(__DIR__) . '/views/app/search.php');
        $this->assertStringContainsString('search-type-filters', $searchView);
        $css = (string) file_get_contents(dirname(__DIR__) . '/public/assets/css/app.css');
        $this->assertStringContainsString('search-hit', $css);
        $this->assertStringContainsString('button.biz-hero-cta', $css);
        $this->assertStringContainsString('.biz-everything {', $css);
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
