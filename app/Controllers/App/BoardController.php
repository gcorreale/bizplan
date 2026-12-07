<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Uploader;
use App\Core\Validator;
use App\Core\View;
use App\Models\BoardPost;
use App\Models\HouseholdAccess;
use App\Services\StorageQuota;

final class BoardController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'board', HouseholdAccess::ACTION_VIEW, '/app');
        $ids = HouseholdAccess::visibleMemberIds($uid, 'board');
        $q = mb_substr(trim($request->string('q')), 0, 120);
        $stato = strtolower(trim($request->string('stato', 'attivi')));
        if (!in_array($stato, ['attivi', 'nascosti', 'tutti'], true)) {
            $stato = 'attivi';
        }
        $vista = strtolower(trim($request->string('vista', 'griglia')));
        if ($vista === 'riquadri') {
            $vista = 'griglia';
        }
        if (!in_array($vista, ['griglia', 'elenco'], true)) {
            $vista = 'griglia';
        }
        $perPage = normalize_per_page($request->input('per_page', 25));
        $page = max(1, (int) $request->input('page', 1));

        $allPosts = BoardPost::listed($ids, $uid, $q, $stato);
        [$posts, $page, $totalPages, $totalRows] = paginate_slice($allPosts, $page, $perPage);

        $notices = BoardPost::pendingReadNotices($uid);
        if ($notices !== []) {
            BoardPost::markNoticesSeen($uid);
        }
        // Segna come letti i post-it condivisi degli altri quando si apre la bacheca (solo attivi in pagina).
        BoardPost::markListedAsRead($posts, $uid);

        $readersByPost = [];
        $attachmentsByPost = [];
        foreach ($posts as $post) {
            $pid = (int) ($post['id'] ?? 0);
            if ($pid < 1) {
                continue;
            }
            $attachmentsByPost[$pid] = BoardPost::attachments($pid);
            if ((int) ($post['user_id'] ?? 0) === $uid && (int) ($post['shared_with_family'] ?? 0) === 1) {
                $readersByPost[$pid] = BoardPost::readers($pid);
            }
        }

        View::render('app.board', [
            'title' => 'Bacheca',
            'posts' => $posts,
            'query' => $q,
            'stato' => $stato,
            'vista' => $vista,
            'perPage' => $perPage,
            'page' => $page,
            'totalPages' => $totalPages,
            'totalRows' => $totalRows,
            'currentUserId' => $uid,
            'canEdit' => HouseholdAccess::can($uid, 'board', HouseholdAccess::ACTION_EDIT),
            'readNotices' => $notices,
            'readersByPost' => $readersByPost,
            'attachmentsByPost' => $attachmentsByPost,
            'unreadCount' => 0,
        ], 'app');
    }

    public function create(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'board', HouseholdAccess::ACTION_EDIT, '/app/bacheca');
        View::render('app.board-form', [
            'title' => 'Nuovo post-it',
            'post' => null,
            'attachments' => [],
            'currentUserId' => $uid,
        ], 'app');
    }

    public function store(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'board', HouseholdAccess::ACTION_EDIT, '/app/bacheca');
        $payload = $this->payload($request, $uid);
        $now = date('Y-m-d H:i:s');
        $id = BoardPost::create([
            'user_id' => $uid,
            ...$payload,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->storeAttachments($request, $id, $uid);
        Session::flash('success', 'Post-it pubblicato in bacheca.');
        Response::redirect('/app/bacheca');
    }

    public function show(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'board', HouseholdAccess::ACTION_VIEW, '/app/bacheca');
        $post = BoardPost::visibleTo((int) $request->param('id'), $uid);
        if ($post === null) {
            Response::abort(404, 'Post-it non trovato.');
        }
        BoardPost::markRead((int) $post['id'], $uid, (int) $post['user_id']);
        View::render('app.board-show', [
            'title' => trim((string) ($post['title'] ?? '')) !== '' ? (string) $post['title'] : 'Post-it',
            'post' => $post,
            'attachments' => BoardPost::attachments((int) $post['id']),
            'readers' => ((int) $post['user_id'] === $uid && (int) ($post['shared_with_family'] ?? 0) === 1)
                ? BoardPost::readers((int) $post['id'])
                : [],
            'currentUserId' => $uid,
            'canEdit' => HouseholdAccess::canEditRecord(
                $uid,
                (int) $post['user_id'],
                'board',
                (int) ($post['shared_with_family'] ?? 0) === 1
            ),
        ], 'app');
    }

    public function edit(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'board', HouseholdAccess::ACTION_EDIT, '/app/bacheca');
        $post = BoardPost::findManageable((int) $request->param('id'), $uid, 'board', 'Post-it non trovato.');
        View::render('app.board-form', [
            'title' => 'Modifica post-it',
            'post' => $post,
            'attachments' => BoardPost::attachments((int) $post['id']),
            'currentUserId' => $uid,
        ], 'app');
    }

    public function update(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'board', HouseholdAccess::ACTION_EDIT, '/app/bacheca');
        $post = BoardPost::findManageable((int) $request->param('id'), $uid, 'board', 'Post-it non trovato.');
        $payload = $this->payload($request, $uid);
        BoardPost::updateById((int) $post['id'], $payload);
        $this->storeAttachments($request, (int) $post['id'], $uid);
        Session::flash('success', 'Post-it aggiornato.');
        Response::redirect('/app/bacheca/' . (int) $post['id']);
    }

    public function destroy(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'board', HouseholdAccess::ACTION_EDIT, '/app/bacheca');
        $post = BoardPost::findManageable((int) $request->param('id'), $uid, 'board', 'Post-it non trovato.');
        \App\Services\Trash::discardBoardPost($post, $uid);
        Session::flash('success', 'Post-it spostato nel cestino.');
        Response::redirect('/app/bacheca');
    }

    public function hide(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'board', HouseholdAccess::ACTION_EDIT, '/app/bacheca');
        $id = (int) $request->param('id');
        BoardPost::setHidden($id, $uid, true);
        Session::flash('success', 'Post-it nascosto.');
        Response::redirect('/app/bacheca');
    }

    public function unhide(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'board', HouseholdAccess::ACTION_EDIT, '/app/bacheca');
        $id = (int) $request->param('id');
        BoardPost::setHidden($id, $uid, false);
        Session::flash('success', 'Post-it di nuovo attivo.');
        Response::redirect('/app/bacheca?stato=attivi');
    }

    public function destroyAttachment(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'board', HouseholdAccess::ACTION_EDIT, '/app/bacheca');
        $postId = (int) $request->param('id');
        BoardPost::findManageable($postId, $uid, 'board', 'Post-it non trovato.');
        BoardPost::deleteAttachmentOwned((int) $request->param('attId'), $uid);
        Session::flash('success', 'Allegato eliminato.');
        Response::redirect('/app/bacheca/' . $postId . '/modifica');
    }

    /** @return array<string, mixed> */
    private function payload(Request $request, int $userId): array
    {
        $title = mb_substr(trim($request->string('title')), 0, 200);
        $body = sanitize_rich_text((string) $request->input('body', ''));
        if (mb_strlen(strip_tags($body)) > 8000) {
            Validator::fail($request, ['body' => 'Il testo è troppo lungo.']);
        }
        if ($title === '' && strip_tags($body) === '') {
            Validator::fail($request, ['body' => 'Scrivi un titolo o il testo del post-it.']);
        }
        // Default: condiviso con azienda (checkbox presente = true; assente = false).
        // In creazione se il campo non è inviato ma vogliamo default ON: il form ha checked.
        $wantShared = $request->bool('shared_with_family');
        return [
            'title' => $title,
            'body' => $body,
            'color' => BoardPost::normalizeColor($request->string('color', '#F7E9A0')),
            'shared_with_family' => HouseholdAccess::sharedFlag($userId, 'board', $wantShared),
        ];
    }

    private function storeAttachments(Request $request, int $postId, int $userId): void
    {
        foreach ($this->uploadedFiles($request, 'attachments') as $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            try {
                StorageQuota::assertCanStore($userId, (int) ($file['size'] ?? 0));
                $stored = Uploader::document($file, 'board', 10485760);
                BoardPost::addAttachment($postId, $userId, $stored);
            } catch (\RuntimeException $e) {
                Session::flash('warn', $e->getMessage());
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function uploadedFiles(Request $request, string $key): array
    {
        $file = $request->file($key);
        if ($file === null) {
            return [];
        }
        if (!isset($file['name']) || !is_array($file['name'])) {
            return [$file];
        }
        $out = [];
        foreach ($file['name'] as $i => $name) {
            $out[] = [
                'name' => $name,
                'type' => $file['type'][$i] ?? '',
                'tmp_name' => $file['tmp_name'][$i] ?? '',
                'error' => $file['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size' => $file['size'][$i] ?? 0,
            ];
        }

        return $out;
    }
}
