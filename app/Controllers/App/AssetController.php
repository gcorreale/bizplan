<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Uploader;
use App\Core\View;
use App\Models\CompanyAsset;
use App\Models\Household;

final class AssetController
{
    public function documents(Request $request): void
    {
        $this->index($request, CompanyAsset::KIND_DOCUMENT, 'Documenti aziendali', '/app/documenti');
    }

    public function files(Request $request): void
    {
        $this->index($request, CompanyAsset::KIND_FILE, 'File', '/app/file');
    }

    public function storeDocument(Request $request): void
    {
        $this->store($request, CompanyAsset::KIND_DOCUMENT, '/app/documenti');
    }

    public function storeFile(Request $request): void
    {
        $this->store($request, CompanyAsset::KIND_FILE, '/app/file');
    }

    public function updateDocument(Request $request): void
    {
        $this->updateShare($request, '/app/documenti');
    }

    public function updateFile(Request $request): void
    {
        $this->updateShare($request, '/app/file');
    }

    public function destroyDocument(Request $request): void
    {
        $this->destroy($request, '/app/documenti');
    }

    public function destroyFile(Request $request): void
    {
        $this->destroy($request, '/app/file');
    }

    private function index(Request $request, string $kind, string $title, string $basePath): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        $members = Household::members($uid);
        $ids = array_map(static fn (array $m): int => (int) $m['id'], $members);
        View::render('app.assets', [
            'title' => $title,
            'kind' => $kind,
            'basePath' => $basePath,
            'items' => CompanyAsset::listed($kind, $uid, $hid, $ids),
            'members' => $members,
            'currentUserId' => $uid,
        ], 'app');
    }

    private function store(Request $request, string $kind, string $redirect): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        $file = $request->file('asset');
        if ($file === null) {
            Session::flash('error', 'Seleziona un file da caricare.');
            Response::redirect($redirect);
        }
        try {
            $uploaded = Uploader::document($file, $kind === CompanyAsset::KIND_DOCUMENT ? 'documents' : 'files');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect($redirect);
        }
        $title = mb_substr(trim($request->string('title')), 0, 200);
        if ($title === '') {
            $title = pathinfo($uploaded['original'], PATHINFO_FILENAME) ?: $uploaded['original'];
        }
        [$shareMode, $shareIds] = $this->sharePayload($request, $uid);
        $meta = $kind === CompanyAsset::KIND_DOCUMENT ? $this->documentMeta($request) : [
            'supplier' => '',
            'category' => '',
            'cost_center' => '',
            'description' => '',
            'invoice_number' => '',
            'document_date' => null,
            'currency' => 'EUR',
        ];
        $id = CompanyAsset::create([
            'user_id' => $uid,
            'household_id' => $hid,
            'kind' => $kind,
            'title' => $title,
            'original_name' => $uploaded['original'],
            'path' => $uploaded['path'],
            'mime' => $uploaded['mime'],
            'size_bytes' => $uploaded['size'],
            'share_mode' => $shareMode,
            ...$meta,
        ]);
        if ($shareMode === 'selected') {
            CompanyAsset::replaceShares($id, $shareIds);
        }
        Session::flash('success', 'Caricamento completato.');
        Response::redirect($redirect);
    }

    private function updateShare(Request $request, string $redirect): void
    {
        $uid = Auth::userId();
        $id = (int) $request->param('id');
        $owned = CompanyAsset::findOwned($id, $uid);
        [$shareMode, $shareIds] = $this->sharePayload($request, $uid);
        $title = mb_substr(trim($request->string('title')), 0, 200);
        $data = ['share_mode' => $shareMode];
        if ($title !== '') {
            $data['title'] = $title;
        }
        if ((string) ($owned['kind'] ?? '') === CompanyAsset::KIND_DOCUMENT) {
            $data = [...$data, ...$this->documentMeta($request)];
        }
        CompanyAsset::updateById($id, $data);
        if ($shareMode === 'selected') {
            CompanyAsset::replaceShares($id, $shareIds);
        } else {
            CompanyAsset::replaceShares($id, []);
        }
        Session::flash('success', 'Condivisione aggiornata.');
        Response::redirect($redirect);
    }

    private function destroy(Request $request, string $redirect): void
    {
        $uid = Auth::userId();
        try {
            CompanyAsset::deleteWithShares((int) $request->param('id'), $uid);
        } catch (\Throwable) {
            Session::flash('error', 'File non trovato.');
            Response::redirect($redirect);
        }
        Session::flash('success', 'Elemento eliminato.');
        Response::redirect($redirect);
    }

    /**
     * @return array{
     *   supplier:string,
     *   category:string,
     *   cost_center:string,
     *   description:string,
     *   invoice_number:string,
     *   document_date:?string,
     *   currency:string
     * }
     */
    private function documentMeta(Request $request): array
    {
        $date = trim($request->string('document_date'));
        if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            $date = '';
        }
        $currency = strtoupper(mb_substr(trim($request->string('currency', 'EUR')), 0, 8));
        if (!array_key_exists($currency, document_currencies())) {
            $currency = 'EUR';
        }

        return [
            'supplier' => mb_substr(trim($request->string('supplier')), 0, 200),
            'category' => mb_substr(trim($request->string('category')), 0, 160),
            'cost_center' => mb_substr(trim($request->string('cost_center')), 0, 120),
            'description' => mb_substr(trim($request->string('description')), 0, 2000),
            'invoice_number' => mb_substr(trim($request->string('invoice_number')), 0, 80),
            'document_date' => $date !== '' ? $date : null,
            'currency' => $currency,
        ];
    }

    /**
     * @return array{0:string,1:list<int>}
     */
    private function sharePayload(Request $request, int $uid): array
    {
        $mode = $request->string('share_mode', 'private');
        if (!in_array($mode, ['private', 'company', 'selected'], true)) {
            $mode = 'private';
        }
        $raw = $request->input('share_with');
        $ids = [];
        if (is_array($raw)) {
            foreach ($raw as $value) {
                $id = (int) $value;
                if ($id > 0 && $id !== $uid) {
                    $ids[] = $id;
                }
            }
        }
        $allowed = Household::memberIds($uid);
        $ids = array_values(array_filter($ids, static fn (int $id): bool => in_array($id, $allowed, true)));
        if ($mode === 'selected' && $ids === []) {
            $mode = 'private';
        }

        return [$mode, $ids];
    }
}
