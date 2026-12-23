<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

final class BoardViewTest extends TestCase
{
    public function testBoardShowsPermissionSummarySelectionAndBulkActions(): void
    {
        $html = $this->render([
            $this->post(11, 'Riunione', 0),
            $this->post(12, 'Archivio', 1),
        ], [
            'query' => 'sede',
            'stato' => 'tutti',
            'vista' => 'elenco',
            'perPage' => 10,
            'page' => 2,
            'boardTotal' => 7,
            'boardVisible' => 5,
            'boardHidden' => 2,
        ]);

        $this->assertStringContainsString('data-board-summary', $html);
        $this->assertStringContainsString('Post-it totali: <strong>7</strong>', $html);
        $this->assertStringContainsString('Visibili: <strong>5</strong>', $html);
        $this->assertStringContainsString('Nascosti: <strong>2</strong>', $html);
        $this->assertStringContainsString('Riepilogo di tutta la bacheca che puoi vedere, anche con un filtro attivo.', $html);
        $this->assertStringContainsString('id="board-bulk"', $html);
        $this->assertStringContainsString('action="/app/bacheca/massive"', $html);
        $this->assertStringContainsString('Seleziona tutti', $html);
        $this->assertStringContainsString('data-board-select-all', $html);
        $this->assertStringContainsString('name="azione" value="nascondi" data-confirm="Nascondere i post-it selezionati?"', $html);
        $this->assertStringContainsString('name="azione" value="mostra" data-confirm="Mostrare i post-it selezionati?"', $html);
        $this->assertStringContainsString('name="azione" value="elimina" data-confirm="Spostare nel cestino i post-it selezionati?"', $html);
        $this->assertStringContainsString('name="ids[]"', $html);
        $this->assertStringContainsString('form="board-bulk"', $html);
        $this->assertStringContainsString('data-board-pick', $html);
        $this->assertStringContainsString('value="11"', $html);
        $this->assertStringContainsString('value="12"', $html);
        $this->assertStringContainsString(
            'name="to" value="/app/bacheca?q=sede&amp;stato=tutti&amp;vista=elenco&amp;per_page=10&amp;page=2"',
            $html
        );
        $this->assertStringNotContainsString(' style=', $html);
        $this->assertStringNotContainsString('<script', $html);

        $bulk = substr($html, (int) strpos($html, 'id="board-bulk"'));
        $bulk = substr($bulk, 0, (int) strpos($bulk, '</form>'));
        $this->assertStringNotContainsString('<form', $bulk);

        $grid = $this->render([$this->post(11, 'Riunione', 0)], ['vista' => 'griglia']);
        $this->assertStringContainsString('board-vista-griglia', $grid);
        $this->assertStringContainsString('data-board-pick', $grid);
        $this->assertStringContainsString('board-note-F7E9A0', $grid);
        $this->assertStringNotContainsString(' style=', $grid);
    }

    public function testViewOnlyBoardHidesSelectionControls(): void
    {
        $html = $this->render([$this->post(11, 'Riunione', 0)], ['canEdit' => false]);
        $this->assertStringContainsString('Post-it totali:', $html);
        $this->assertStringNotContainsString('data-board-pick', $html);
        $this->assertStringNotContainsString('id="board-bulk"', $html);
        $this->assertStringNotContainsString('Seleziona tutti', $html);
    }

    /**
     * @param list<array<string, mixed>> $posts
     * @param array<string, mixed> $overrides
     */
    private function render(array $posts, array $overrides = []): string
    {
        $query = (string) ($overrides['query'] ?? '');
        $stato = (string) ($overrides['stato'] ?? 'attivi');
        $vista = (string) ($overrides['vista'] ?? 'griglia');
        $perPage = (int) ($overrides['perPage'] ?? 25);
        $page = (int) ($overrides['page'] ?? 1);
        $totalRows = count($posts);
        $totalPages = 1;
        $boardTotal = (int) ($overrides['boardTotal'] ?? count($posts));
        $boardVisible = (int) ($overrides['boardVisible'] ?? count($posts));
        $boardHidden = (int) ($overrides['boardHidden'] ?? 0);
        $currentUserId = 7;
        $canEdit = array_key_exists('canEdit', $overrides) ? (bool) $overrides['canEdit'] : true;
        $readNotices = [];
        $readersByPost = [];
        $attachmentsByPost = [];
        $authUser = ['id' => 7];
        ob_start();
        require dirname(__DIR__) . '/views/app/board.php';

        return (string) ob_get_clean();
    }

    /** @return array<string, mixed> */
    private function post(int $id, string $title, int $hidden): array
    {
        return [
            'id' => $id,
            'user_id' => 7,
            'title' => $title,
            'body' => 'Testo',
            'color' => '#F7E9A0',
            'shared_with_family' => 1,
            'is_hidden' => $hidden,
            'owner_name' => 'Ada',
            'updated_at' => '2026-03-01 10:00:00',
        ];
    }
}
