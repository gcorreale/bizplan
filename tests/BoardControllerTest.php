<?php

declare(strict_types=1);

namespace Tests;

use App\Controllers\App\BoardController;
use App\Core\Auth;
use App\Core\HttpFlowException;
use App\Core\Request;
use App\Core\Session;
use App\Models\BoardPost;
use App\Models\Household;
use App\Models\User;
use App\Models\TrashItem;

final class BoardControllerTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::start();
        }
        $_SESSION = [];
    }

    public function testIndexSummaryIgnoresActiveFilter(): void
    {
        [$ada] = $this->family();
        $this->post($ada, 'Attivo sede', 0, 1);
        $this->post($ada, 'Nascosto sede', 1, 1);
        $this->post($ada, 'Altro', 0, 1);
        $this->login($ada);

        $flow = $this->invoke('index', new Request('GET', '/app/bacheca', ['q' => 'sede', 'stato' => 'tutti'], [], []));
        $this->assertSame('html', $flow->kind);
        $this->assertStringContainsString('Post-it totali: <strong>3</strong>', $flow->body);
        $this->assertStringContainsString('Visibili: <strong>2</strong>', $flow->body);
        $this->assertStringContainsString('Nascosti: <strong>1</strong>', $flow->body);
        $this->assertStringContainsString('2 risultati', $flow->body);
        $this->assertStringContainsString('data-board-pick', $flow->body);
    }

    public function testBulkHideShowDeleteKeepFiltersAndSkipForbidden(): void
    {
        [$ada, $bea] = $this->family();
        $ownA = $this->post($bea, 'Uno', 0, 1);
        $ownB = $this->post($bea, 'Due', 0, 1);
        $ownHidden = $this->post($bea, 'Gia nascosto', 1, 1);
        $privateAda = $this->post($ada, 'Privato Ada', 0, 0);
        $sharedAda = $this->post($ada, 'Condiviso Ada', 0, 1);
        $back = '/app/bacheca?q=sede&stato=tutti&vista=elenco&per_page=10&page=2';
        $this->login($bea);

        $flow = $this->invoke('bulk', $this->request('POST', '/app/bacheca/massive', [
            'azione' => 'nascondi',
            'ids' => [(string) $ownA, (string) $ownB, (string) $ownHidden, (string) $privateAda],
            'to' => $back,
        ]));
        $this->assertSame('redirect', $flow->kind);
        $this->assertSame($back, $flow->target);
        $this->assertSame(1, (int) BoardPost::find($ownA)['is_hidden']);
        $this->assertSame(1, (int) BoardPost::find($ownB)['is_hidden']);
        $this->assertSame(1, (int) BoardPost::find($ownHidden)['is_hidden']);
        $this->assertSame(0, (int) BoardPost::find($privateAda)['is_hidden']);
        $this->assertSame(
            '2 post-it nascosti. 1 saltato (già nascosto). 1 saltato (senza permesso).',
            $_SESSION['_flash']['success'] ?? ''
        );

        $counts = BoardPost::visibilityCounts([$ada, $bea], $bea);
        $this->assertSame(4, $counts['total']);
        $this->assertSame(1, $counts['visible']);
        $this->assertSame(3, $counts['hidden']);

        $flow = $this->invoke('bulk', $this->request('POST', '/app/bacheca/massive', [
            'azione' => 'mostra',
            'ids' => [(string) $ownA, (string) $ownB],
            'to' => $back,
        ]));
        $this->assertSame($back, $flow->target);
        $this->assertSame(0, (int) BoardPost::find($ownA)['is_hidden']);
        $this->assertSame(0, (int) BoardPost::find($ownB)['is_hidden']);
        $this->assertSame('2 post-it di nuovo attivi.', $_SESSION['_flash']['success'] ?? '');

        $flow = $this->invoke('bulk', $this->request('POST', '/app/bacheca/massive', [
            'azione' => 'elimina',
            'ids' => [(string) $ownA, (string) $sharedAda, (string) $privateAda],
            'to' => $back,
        ]));
        $this->assertSame($back, $flow->target);
        $this->assertNull(BoardPost::find($ownA));
        $this->assertNull(BoardPost::find($sharedAda));
        $this->assertNotNull(BoardPost::find($privateAda));
        $this->assertSame('2 post-it spostati nel cestino. 1 saltato (senza permesso).', $_SESSION['_flash']['success'] ?? '');
        $this->assertSame(2, TrashItem::countForUser($bea));

        $flow = $this->invoke('bulk', $this->request('POST', '/app/bacheca/massive', [
            'azione' => 'nascondi',
            'to' => $back,
        ]));
        $this->assertSame($back, $flow->target);
        $this->assertSame('Seleziona almeno un post-it.', $_SESSION['_flash']['error'] ?? '');

        $flow = $this->invoke('bulk', $this->request('POST', '/app/bacheca/massive', [
            'azione' => 'elimina',
            'ids' => [(string) $ownB],
            'to' => 'https://evil.example/app',
        ]));
        $this->assertSame('/app/bacheca', $flow->target);
        $this->assertNull(BoardPost::find($ownB));
    }

    public function testSingleHideKeepsListFilters(): void
    {
        [$ada] = $this->family();
        $id = $this->post($ada, 'Uno', 0, 1);
        $this->login($ada);
        $back = '/app/bacheca?q=uno&stato=tutti&vista=elenco';
        $flow = $this->invoke('hide', $this->request('POST', '/app/bacheca/' . $id . '/nascondi', ['to' => $back], $id));
        $this->assertSame($back, $flow->target);
        $this->assertSame(1, (int) BoardPost::find($id)['is_hidden']);
    }

    private function post(int $userId, string $title, int $hidden, int $shared): int
    {
        $now = date('Y-m-d H:i:s');

        return BoardPost::create([
            'user_id' => $userId,
            'title' => $title,
            'body' => $title,
            'color' => '#F7E9A0',
            'shared_with_family' => $shared,
            'is_hidden' => $hidden,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /** @param array<string, mixed> $body */
    private function request(string $method, string $path, array $body = [], ?int $id = null): Request
    {
        $request = new Request($method, $path, [], $body, []);
        if ($id !== null) {
            $request->setParams(['id' => (string) $id]);
        }

        return $request;
    }

    private function invoke(string $method, Request $request): HttpFlowException
    {
        try {
            (new BoardController())->{$method}($request);
            $this->fail($method . ' doveva terminare con html/redirect/abort');
        } catch (HttpFlowException $e) {
            return $e;
        }
    }

    private function login(int $userId): void
    {
        $user = User::find($userId);
        $this->assertNotNull($user);
        Auth::loginUser($user);
    }

    /** @return array{0:int,1:int} */
    private function family(): array
    {
        $ada = User::create([
            'name' => 'Ada',
            'email' => 'ada-board-ctrl@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        $bea = User::create([
            'name' => 'Bea',
            'email' => 'bea-board-ctrl@example.test',
            'password' => 'not-a-login-hash',
            'status' => 1,
        ]);
        Household::ensure($ada);
        $invite = Household::invite($ada, 'bea-board-ctrl@example.test');
        Household::acceptToken($bea, $invite['token']);

        return [$ada, $bea];
    }
}
