<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\App;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Uploader;
use App\Core\View;
use App\Models\CompanyAsset;
use App\Models\CompanyAssetFolder;
use App\Models\Deadline;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Core\SafeProcess;
use App\Services\FileLibrary;
use App\Services\FilePreview;
use App\Services\P7mExtractor;
use App\Services\StorageQuota;

final class AssetController
{
    public function documents(Request $request): void
    {
        HouseholdAccess::require(Auth::userId(), 'documents', HouseholdAccess::ACTION_VIEW, '/app/azienda');
        $this->index(
            $request,
            CompanyAsset::KIND_DOCUMENT,
            'documents',
            'Documenti aziendali',
            '/app/documenti',
            true
        );
    }

    public function createDocument(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'documents', HouseholdAccess::ACTION_EDIT, '/app/documenti');
        $hid = Household::ensure($uid);
        $canViewShared = HouseholdAccess::can($uid, 'documents', HouseholdAccess::ACTION_VIEW);
        $members = $canViewShared ? Household::members($uid) : array_values(array_filter(
            Household::members($uid),
            static fn (array $m): bool => (int) $m['id'] === $uid
        ));
        $folderId = $this->resolveFolderId($request, $hid, CompanyAsset::KIND_DOCUMENT);
        View::render('app.assets-upload', [
            'title' => 'Aggiungi documento aziendale',
            'kind' => CompanyAsset::KIND_DOCUMENT,
            'basePath' => '/app/documenti',
            'members' => $members,
            'currentUserId' => $uid,
            'canEditShared' => HouseholdAccess::can($uid, 'documents', HouseholdAccess::ACTION_EDIT),
            'fileTypes' => [],
            'defaultShareMode' => 'company',
            'folderId' => $folderId,
            'folderOptions' => CompanyAssetFolder::optionsTree($hid, CompanyAsset::KIND_DOCUMENT),
            'folderBreadcrumb' => $folderId !== null
                ? CompanyAssetFolder::breadcrumb($folderId, $hid, CompanyAsset::KIND_DOCUMENT)
                : [],
        ], 'app');
    }

    public function files(Request $request): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        $canViewShared = HouseholdAccess::can($uid, 'files', HouseholdAccess::ACTION_VIEW);
        $members = $canViewShared ? Household::members($uid) : array_values(array_filter(
            Household::members($uid),
            static fn (array $m): bool => (int) $m['id'] === $uid
        ));
        $ids = array_map(static fn (array $m): int => (int) $m['id'], $members);
        // FileLibrary elenca solo kind=file: i documenti aziendali non appaiono qui.
        $items = FileLibrary::listed($uid, $hid, $ids);
        if (!$canViewShared) {
            $items = array_values(array_filter(
                $items,
                static fn (array $row): bool => (int) ($row['user_id'] ?? 0) === $uid
            ));
        }
        $folderId = $this->resolveFolderId($request, $hid, CompanyAsset::KIND_FILE);
        $folders = CompanyAssetFolder::childrenOf($hid, CompanyAsset::KIND_FILE, $folderId);
        $q = mb_substr($request->string('q'), 0, 120);
        $share = mb_substr($request->string('condivisione'), 0, 40);
        $fileType = mb_substr($request->string('tipo'), 0, 80);
        $source = mb_substr($request->string('origine'), 0, 40);
        $items = $this->filterItemsByFolder($items, $folderId, true);
        if ($q !== '') {
            $needle = mb_strtolower($q);
            $folders = array_values(array_filter(
                $folders,
                static fn (array $row): bool => str_contains(mb_strtolower((string) ($row['name'] ?? '')), $needle)
            ));
            $items = array_values(array_filter($items, static function (array $row) use ($needle): bool {
                $hay = mb_strtolower(
                    (string) ($row['title'] ?? '') . ' ' .
                    (string) ($row['original_name'] ?? '') . ' ' .
                    (string) ($row['detail'] ?? '') . ' ' .
                    (string) ($row['source_label'] ?? '') . ' ' .
                    (string) ($row['owner_name'] ?? '')
                );

                return str_contains($hay, $needle);
            }));
        }
        if (in_array($share, ['private', 'company', 'selected'], true)) {
            $items = array_values(array_filter(
                $items,
                static fn (array $row): bool => (string) ($row['share_mode'] ?? '') === $share
            ));
        }
        if ($fileType !== '') {
            $items = array_values(array_filter(
                $items,
                static fn (array $row): bool => (string) ($row['file_type'] ?? '') === $fileType
            ));
        }
        if ($source !== '' && isset(FileLibrary::sourceLabels()[$source])) {
            $items = array_values(array_filter(
                $items,
                static fn (array $row): bool => (string) ($row['source'] ?? '') === $source
            ));
        }
        $perPage = normalize_per_page($request->input('per_page', 25));
        $page = max(1, $request->int('page', 1));
        [$pageItems, $page, $totalPages, $totalRows] = paginate_slice($items, $page, $perPage);
        $notices = CompanyAsset::pendingReadNotices($uid, CompanyAsset::KIND_FILE);
        if ($notices !== []) {
            CompanyAsset::markNoticesSeen($uid, CompanyAsset::KIND_FILE);
        }
        CompanyAsset::markListedAsRead($pageItems, $uid);
        $readersByAsset = [];
        foreach ($pageItems as $row) {
            $aid = (int) ($row['asset_id'] ?? $row['id'] ?? 0);
            if ($aid < 1 || (int) ($row['user_id'] ?? 0) !== $uid) {
                continue;
            }
            $mode = (string) ($row['share_mode'] ?? 'private');
            if (!in_array($mode, ['company', 'selected'], true)) {
                continue;
            }
            $readersByAsset[$aid] = CompanyAsset::readers($aid);
        }
        View::render('app.assets', [
            'title' => 'Files',
            'kind' => CompanyAsset::KIND_FILE,
            'basePath' => '/app/file',
            'createPath' => $this->folderHref('/app/file/carica', $folderId),
            'folderCreatePath' => $this->folderHref('/app/file/cartelle/nuova', $folderId),
            'items' => $pageItems,
            'folders' => $folders,
            'folderId' => $folderId,
            'folderBreadcrumb' => $folderId !== null
                ? CompanyAssetFolder::breadcrumb($folderId, $hid, CompanyAsset::KIND_FILE)
                : [],
            'folderOptions' => CompanyAssetFolder::optionsTree($hid, CompanyAsset::KIND_FILE),
            'folderCounts' => CompanyAssetFolder::contentCounts(
                $hid,
                CompanyAsset::KIND_FILE,
                array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $folders)
            ),
            'canManageFolders' => true,
            'libraryMode' => true,
            'members' => $members,
            'currentUserId' => $uid,
            'canEditShared' => HouseholdAccess::can($uid, 'files', HouseholdAccess::ACTION_EDIT),
            'listOnly' => true,
            'q' => $q,
            'shareFilter' => $share,
            'typeFilter' => $fileType,
            'sourceFilter' => $source,
            'fileTypes' => file_types($hid),
            'sourceLabels' => FileLibrary::sourceLabels(),
            'perPage' => $perPage,
            'page' => $page,
            'totalPages' => $totalPages,
            'totalRows' => $totalRows,
            'readNotices' => $notices,
            'readersByAsset' => $readersByAsset,
        ], 'app');
    }

    public function createFile(Request $request): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        $canViewShared = HouseholdAccess::can($uid, 'files', HouseholdAccess::ACTION_VIEW);
        $members = $canViewShared ? Household::members($uid) : array_values(array_filter(
            Household::members($uid),
            static fn (array $m): bool => (int) $m['id'] === $uid
        ));
        $folderId = $this->resolveFolderId($request, $hid, CompanyAsset::KIND_FILE);
        View::render('app.assets-upload', [
            'title' => 'Carica file',
            'kind' => CompanyAsset::KIND_FILE,
            'basePath' => '/app/file',
            'members' => $members,
            'currentUserId' => $uid,
            'canEditShared' => HouseholdAccess::can($uid, 'files', HouseholdAccess::ACTION_EDIT),
            'fileTypes' => file_types($hid),
            'defaultShareMode' => 'private',
            'folderId' => $folderId,
            'folderOptions' => CompanyAssetFolder::optionsTree($hid, CompanyAsset::KIND_FILE),
            'folderBreadcrumb' => $folderId !== null
                ? CompanyAssetFolder::breadcrumb($folderId, $hid, CompanyAsset::KIND_FILE)
                : [],
        ], 'app');
    }

    public function createDocumentFolder(Request $request): void
    {
        $uid = Auth::userId();
        HouseholdAccess::require($uid, 'documents', HouseholdAccess::ACTION_EDIT, '/app/documenti');
        $hid = Household::ensure($uid);
        $folderId = $this->resolveFolderId($request, $hid, CompanyAsset::KIND_DOCUMENT);
        View::render('app.assets-folder-form', [
            'title' => 'Nuova cartella',
            'kind' => CompanyAsset::KIND_DOCUMENT,
            'basePath' => '/app/documenti',
            'folderId' => $folderId,
            'folderOptions' => CompanyAssetFolder::optionsTree($hid, CompanyAsset::KIND_DOCUMENT),
            'folderBreadcrumb' => $folderId !== null
                ? CompanyAssetFolder::breadcrumb($folderId, $hid, CompanyAsset::KIND_DOCUMENT)
                : [],
        ], 'app');
    }

    public function createFileFolder(Request $request): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        $folderId = $this->resolveFolderId($request, $hid, CompanyAsset::KIND_FILE);
        View::render('app.assets-folder-form', [
            'title' => 'Nuova cartella',
            'kind' => CompanyAsset::KIND_FILE,
            'basePath' => '/app/file',
            'folderId' => $folderId,
            'folderOptions' => CompanyAssetFolder::optionsTree($hid, CompanyAsset::KIND_FILE),
            'folderBreadcrumb' => $folderId !== null
                ? CompanyAssetFolder::breadcrumb($folderId, $hid, CompanyAsset::KIND_FILE)
                : [],
        ], 'app');
    }

    public function storeDocumentFolder(Request $request): void
    {
        $this->storeFolder($request, CompanyAsset::KIND_DOCUMENT, 'documents', '/app/documenti');
    }

    public function storeFileFolder(Request $request): void
    {
        $this->storeFolder($request, CompanyAsset::KIND_FILE, 'files', '/app/file');
    }

    public function moveDocument(Request $request): void
    {
        $this->moveAsset($request, CompanyAsset::KIND_DOCUMENT, 'documents', '/app/documenti');
    }

    public function moveFile(Request $request): void
    {
        $this->moveAsset($request, CompanyAsset::KIND_FILE, 'files', '/app/file');
    }

    public function bulkDocuments(Request $request): void
    {
        $this->bulkAssets($request, CompanyAsset::KIND_DOCUMENT, 'documents', '/app/documenti');
    }

    public function bulkFiles(Request $request): void
    {
        $this->bulkAssets($request, CompanyAsset::KIND_FILE, 'files', '/app/file');
    }

    public function updateDocumentFolder(Request $request): void
    {
        $this->updateFolder($request, CompanyAsset::KIND_DOCUMENT, 'documents', '/app/documenti');
    }

    public function updateFileFolder(Request $request): void
    {
        $this->updateFolder($request, CompanyAsset::KIND_FILE, 'files', '/app/file');
    }

    public function destroyDocumentFolder(Request $request): void
    {
        $this->destroyFolder($request, CompanyAsset::KIND_DOCUMENT, 'documents', '/app/documenti');
    }

    public function destroyFileFolder(Request $request): void
    {
        $this->destroyFolder($request, CompanyAsset::KIND_FILE, 'files', '/app/file');
    }

    public function storeDocument(Request $request): void
    {
        $this->store($request, CompanyAsset::KIND_DOCUMENT, 'documents', '/app/documenti');
    }

    public function storeFile(Request $request): void
    {
        $this->store($request, CompanyAsset::KIND_FILE, 'files', '/app/file');
    }

    public function updateDocument(Request $request): void
    {
        $this->updateShare($request, 'documents', '/app/documenti');
    }

    public function updateFile(Request $request): void
    {
        $this->updateShare($request, 'files', '/app/file');
    }

    public function destroyDocument(Request $request): void
    {
        $this->destroy($request, 'documents', '/app/documenti');
    }

    public function destroyFile(Request $request): void
    {
        $this->destroy($request, 'files', '/app/file');
    }

    public function downloadFile(Request $request): void
    {
        $uid = Auth::userId();
        $asset = CompanyAsset::visibleTo((int) $request->param('id'), $uid);
        if ($asset === null || (string) ($asset['kind'] ?? '') !== CompanyAsset::KIND_FILE) {
            Response::abort(404, 'File non trovato.');
        }
        CompanyAsset::markRead((int) ($asset['id'] ?? 0), $uid, (int) ($asset['user_id'] ?? 0));
        $path = (string) ($asset['path'] ?? '');
        if ($path === '' || !str_starts_with($path, '/uploads/')) {
            Response::abort(404, 'File non trovato.');
        }
        $full = FilePreview::safeResolveUpload($path);
        if ($full === null) {
            Response::abort(404, 'File non trovato.');
        }
        $body = (string) file_get_contents($full);
        $name = (string) ($asset['original_name'] ?? basename($path));
        $mime = (string) ($asset['mime'] ?? 'application/octet-stream');
        Response::download($body, $name !== '' ? $name : 'file.bin', $mime !== '' ? $mime : 'application/octet-stream');
    }

    public function previewMetaFile(Request $request): void
    {
        $this->previewMeta($request, CompanyAsset::KIND_FILE, 'files', '/app/file');
    }

    public function previewMetaDocument(Request $request): void
    {
        $this->previewMeta($request, CompanyAsset::KIND_DOCUMENT, 'documents', '/app/documenti');
    }

    public function previewContentFile(Request $request): void
    {
        $this->previewContent($request, CompanyAsset::KIND_FILE, 'files');
    }

    public function previewContentDocument(Request $request): void
    {
        $this->previewContent($request, CompanyAsset::KIND_DOCUMENT, 'documents');
    }

    public function previewPdfFile(Request $request): void
    {
        $this->previewPdf($request, CompanyAsset::KIND_FILE, 'files');
    }

    public function previewPdfDocument(Request $request): void
    {
        $this->previewPdf($request, CompanyAsset::KIND_DOCUMENT, 'documents');
    }

    private function previewMeta(Request $request, string $kind, string $section, string $basePath): void
    {
        try {
            $uid = Auth::userId();
            if ($kind === CompanyAsset::KIND_DOCUMENT && !HouseholdAccess::can($uid, $section, HouseholdAccess::ACTION_VIEW)) {
                Response::json(['error' => 'Non hai i permessi per vedere i documenti aziendali.'], 403);
            }
            $asset = $this->authorizedAsset($request, $uid, $kind);
            CompanyAsset::markRead((int) ($asset['id'] ?? 0), $uid, (int) ($asset['user_id'] ?? 0));
            $id = (int) ($asset['id'] ?? 0);
            $name = (string) ($asset['original_name'] ?? 'file.bin');
            $mime = (string) ($asset['mime'] ?? 'application/octet-stream');
            $viewer = FilePreview::viewerFor($name, $mime);
            $serverPdf = false;
            try {
                $serverPdf = FilePreview::sofficeAvailable();
            } catch (\Throwable $e) {
                SafeProcess::log('previewMeta sofficeAvailable: ' . $e->getMessage());
                $serverPdf = false;
            }
            $payload = [
                'id' => $id,
                'kind' => $kind,
                'name' => $name,
                'title' => (string) (($asset['title'] ?? '') !== '' ? $asset['title'] : $name),
                'mime' => $mime,
                'size' => (int) ($asset['size_bytes'] ?? 0),
                'viewer' => $viewer,
                'content_url' => $basePath . '/' . $id . '/contenuto',
                'download_url' => $kind === CompanyAsset::KIND_FILE
                    ? ($basePath . '/' . $id . '/scarica')
                    : (string) ($asset['path'] ?? ''),
                'extracted' => false,
                'extracted_name' => null,
                'extracted_mime' => null,
                'extracted_viewer' => null,
                'save_pdf' => [
                    'mode' => $viewer === 'pdf' ? 'original' : 'client',
                    'server_available' => $serverPdf,
                    'url' => $basePath . '/' . $id . '/pdf',
                ],
                'error' => null,
            ];

            if ($viewer === 'p7m') {
                $full = FilePreview::safeResolveUpload((string) ($asset['path'] ?? ''));
                if ($full === null) {
                    Response::json([
                        'error' => 'File non trovato sul server.',
                        'viewer' => 'p7m',
                        'name' => $name,
                        'id' => $id,
                    ], 404);
                }
                try {
                    $extracted = P7mExtractor::extractFromFile($full, $name);
                    $innerViewer = FilePreview::viewerFor($extracted['name'], $extracted['mime'], $extracted['content']);
                    $payload['extracted'] = true;
                    $payload['extracted_name'] = $extracted['name'];
                    $payload['extracted_mime'] = $extracted['mime'];
                    $payload['extracted_viewer'] = $innerViewer;
                    $payload['viewer'] = $innerViewer;
                    $payload['content_url'] = $basePath . '/' . $id . '/contenuto?extract=1';
                    $payload['download_extracted_url'] = $basePath . '/' . $id . '/contenuto?extract=1&download=1';
                    $payload['size'] = strlen($extracted['content']);
                    $payload['save_pdf'] = [
                        'mode' => $innerViewer === 'pdf' ? 'original' : 'client',
                        'server_available' => $serverPdf,
                        'url' => $basePath . '/' . $id . '/pdf?extract=1',
                    ];
                    if ($innerViewer === 'doc') {
                        $payload['error'] = FilePreview::unsupportedMessage('doc', $extracted['name']);
                    } elseif (!FilePreview::isPreviewable($innerViewer) || $innerViewer === 'p7m') {
                        $payload['error'] = 'Contenuto estratto dal P7M non visualizzabile in anteprima ('
                            . ($extracted['name'] !== '' ? $extracted['name'] : $extracted['mime']) . ').';
                    }
                } catch (\Throwable $e) {
                    SafeProcess::log('previewMeta P7M: ' . $e->getMessage());
                    $payload['error'] = $e->getMessage();
                    $payload['viewer'] = 'unsupported';
                }
            } elseif ($viewer === 'doc') {
                $payload['error'] = FilePreview::unsupportedMessage('doc', $name);
            } elseif (!FilePreview::isPreviewable($viewer)) {
                $payload['error'] = FilePreview::unsupportedMessage($viewer, $name);
            }

            Response::json($payload);
        } catch (\Throwable $e) {
            SafeProcess::log('previewMeta fatal: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            Response::json([
                'error' => 'Anteprima non disponibile: ' . $e->getMessage(),
                'viewer' => 'unsupported',
            ], 422);
        }
    }

    private function previewContent(Request $request, string $kind, string $section): void
    {
        try {
            $uid = Auth::userId();
            if ($kind === CompanyAsset::KIND_DOCUMENT && !HouseholdAccess::can($uid, $section, HouseholdAccess::ACTION_VIEW)) {
                Response::json(['error' => 'Non hai i permessi per vedere i documenti aziendali.'], 403);
            }
            $asset = $this->authorizedAsset($request, $uid, $kind);
            CompanyAsset::markRead((int) ($asset['id'] ?? 0), $uid, (int) ($asset['user_id'] ?? 0));
            $full = FilePreview::safeResolveUpload((string) ($asset['path'] ?? ''));
            if ($full === null) {
                Response::json(['error' => 'File non trovato.'], 404);
            }
            $name = (string) ($asset['original_name'] ?? basename((string) $asset['path']));
            $mime = (string) ($asset['mime'] ?? 'application/octet-stream');
            $extract = $request->string('extract') === '1' || $request->string('extract') === 'true';
            $download = $request->string('download') === '1' || $request->string('download') === 'true';

            if ($extract || FilePreview::viewerFor($name, $mime) === 'p7m') {
                try {
                    $extracted = P7mExtractor::extractFromFile($full, $name);
                } catch (\Throwable $e) {
                    SafeProcess::log('previewContent P7M: ' . $e->getMessage());
                    Response::json(['error' => $e->getMessage()], 422);
                }
                $body = $extracted['content'];
                $outName = $extracted['name'];
                $outMime = $extracted['mime'];
            } else {
                $body = (string) file_get_contents($full);
                $outName = $name;
                $outMime = $mime !== '' ? $mime : 'application/octet-stream';
            }

            if ($download) {
                Response::download($body, $outName, $outMime);
            }

            $safeAscii = preg_replace('/[^\x20-\x7E]/', '_', preg_replace('/[\r\n"\\\\]/', '_', $outName) ?? 'file.bin') ?: 'file.bin';
            $utfName = rawurlencode(str_replace(["\r", "\n"], '', $outName));
            http_response_code(200);
            header('Content-Type: ' . $outMime);
            header('Content-Length: ' . (string) strlen($body));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, no-store');
            header('Content-Disposition: inline; filename="' . $safeAscii . '"; filename*=UTF-8\'\'' . $utfName);
            echo $body;
            exit;
        } catch (\Throwable $e) {
            SafeProcess::log('previewContent fatal: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            Response::json(['error' => 'Contenuto non disponibile: ' . $e->getMessage()], 422);
        }
    }

    private function previewPdf(Request $request, string $kind, string $section): void
    {
        $cleanup = null;
        try {
            $uid = Auth::userId();
            if ($kind === CompanyAsset::KIND_DOCUMENT && !HouseholdAccess::can($uid, $section, HouseholdAccess::ACTION_VIEW)) {
                Response::json(['error' => 'Non hai i permessi per vedere i documenti aziendali.'], 403);
            }
            $asset = $this->authorizedAsset($request, $uid, $kind);
            $full = FilePreview::safeResolveUpload((string) ($asset['path'] ?? ''));
            if ($full === null) {
                Response::json(['error' => 'File non trovato.'], 404);
            }
            $name = (string) ($asset['original_name'] ?? 'file.bin');
            $extract = $request->string('extract') === '1' || $request->input('extract') === '1';
            $sourcePath = $full;
            $sourceName = $name;

            if ($extract || FilePreview::viewerFor($name, (string) ($asset['mime'] ?? '')) === 'p7m') {
                $extracted = P7mExtractor::extractFromFile($full, $name);
                $sourceName = $extracted['name'];
                if ($extracted['ext'] === 'pdf' || str_starts_with($extracted['content'], '%PDF')) {
                    Response::download($extracted['content'], P7mExtractor::stripP7mExtension($name) ?: 'documento.pdf', 'application/pdf');
                }
                $base = App::path('storage/cache/pdf-convert');
                if (!is_dir($base)) {
                    @mkdir($base, 0750, true);
                }
                if (!is_dir($base) || !is_writable($base)) {
                    $base = rtrim((string) sys_get_temp_dir(), "/\\") . '/bizplan-pdf-convert';
                    @mkdir($base, 0750, true);
                }
                $dir = $base . '/src' . bin2hex(random_bytes(6));
                @mkdir($dir, 0750, true);
                $tmpSource = $dir . '/' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $sourceName);
                file_put_contents($tmpSource, $extracted['content']);
                $sourcePath = $tmpSource;
                $cleanup = $dir;
            } elseif (FilePreview::viewerFor($name, (string) ($asset['mime'] ?? '')) === 'pdf') {
                $body = (string) file_get_contents($full);
                Response::download($body, $name, 'application/pdf');
            }

            $result = FilePreview::convertToPdf($sourcePath, $sourceName);
            if (empty($result['ok']) || empty($result['path'])) {
                if ($cleanup !== null) {
                    FilePreview::cleanupConvertDir($cleanup);
                }
                Response::json([
                    'error' => (string) ($result['error'] ?? 'Conversione non disponibile.'),
                    'fallback' => 'client',
                    'server_available' => false,
                ], 422);
            }
            $pdf = (string) file_get_contents((string) $result['path']);
            $pdfName = preg_replace('/\.[^.]+$/', '', $sourceName) . '.pdf';
            FilePreview::cleanupConvertDir(isset($result['cleanup']) ? (string) $result['cleanup'] : null);
            if ($cleanup !== null) {
                FilePreview::cleanupConvertDir($cleanup);
            }
            Response::download($pdf, $pdfName !== '' ? $pdfName : 'documento.pdf', 'application/pdf');
        } catch (\Throwable $e) {
            if ($cleanup !== null) {
                FilePreview::cleanupConvertDir($cleanup);
            }
            SafeProcess::log('previewPdf: ' . $e->getMessage());
            Response::json(['error' => $e->getMessage(), 'fallback' => 'client'], 422);
        }
    }

    /** @return array<string, mixed> */
    private function authorizedAsset(Request $request, int $uid, string $kind): array
    {
        $asset = CompanyAsset::visibleTo((int) $request->param('id'), $uid);
        if ($asset === null || (string) ($asset['kind'] ?? '') !== $kind) {
            Response::json(['error' => $kind === CompanyAsset::KIND_DOCUMENT ? 'Documento non trovato.' : 'File non trovato.'], 404);
        }
        return $asset;
    }

    private function index(Request $request, string $kind, string $section, string $title, string $basePath, bool $listOnly = false): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        $canViewShared = HouseholdAccess::can($uid, $section, HouseholdAccess::ACTION_VIEW);
        $members = $canViewShared ? Household::members($uid) : array_values(array_filter(
            Household::members($uid),
            static fn (array $m): bool => (int) $m['id'] === $uid
        ));
        $ids = array_map(static fn (array $m): int => (int) $m['id'], $members);
        $items = CompanyAsset::listed($kind, $uid, $hid, $ids);
        if (!$canViewShared) {
            $items = array_values(array_filter(
                $items,
                static fn (array $row): bool => (int) ($row['user_id'] ?? 0) === $uid
            ));
        }
        $folderId = $this->resolveFolderId($request, $hid, $kind);
        $folders = CompanyAssetFolder::childrenOf($hid, $kind, $folderId);
        $q = mb_substr($request->string('q'), 0, 120);
        $share = mb_substr($request->string('condivisione'), 0, 40);
        $items = $this->filterItemsByFolder($items, $folderId, false);
        if ($q !== '') {
            $needle = mb_strtolower($q);
            $folders = array_values(array_filter(
                $folders,
                static fn (array $row): bool => str_contains(mb_strtolower((string) ($row['name'] ?? '')), $needle)
            ));
            $items = array_values(array_filter($items, static function (array $row) use ($needle): bool {
                $hay = mb_strtolower(
                    (string) ($row['title'] ?? '') . ' ' .
                    (string) ($row['original_name'] ?? '') . ' ' .
                    (string) ($row['description'] ?? '') . ' ' .
                    (string) ($row['supplier'] ?? '') . ' ' .
                    (string) ($row['owner_name'] ?? '')
                );

                return str_contains($hay, $needle);
            }));
        }
        if (in_array($share, ['private', 'company', 'selected'], true)) {
            $items = array_values(array_filter(
                $items,
                static fn (array $row): bool => (string) ($row['share_mode'] ?? '') === $share
            ));
        }
        $perPage = normalize_per_page($request->input('per_page', 25));
        $page = max(1, $request->int('page', 1));
        [$pageItems, $page, $totalPages, $totalRows] = paginate_slice($items, $page, $perPage);
        $notices = [];
        $readersByAsset = [];
        if ($kind === CompanyAsset::KIND_DOCUMENT || $kind === CompanyAsset::KIND_FILE) {
            $notices = CompanyAsset::pendingReadNotices($uid, $kind);
            if ($notices !== []) {
                CompanyAsset::markNoticesSeen($uid, $kind);
            }
            CompanyAsset::markListedAsRead($pageItems, $uid);
            foreach ($pageItems as $row) {
                $aid = (int) ($row['id'] ?? 0);
                if ($aid < 1 || (int) ($row['user_id'] ?? 0) !== $uid) {
                    continue;
                }
                $mode = (string) ($row['share_mode'] ?? 'private');
                if (!in_array($mode, ['company', 'selected'], true)) {
                    continue;
                }
                $readersByAsset[$aid] = CompanyAsset::readers($aid);
            }
        }
        $canManageFolders = $kind === CompanyAsset::KIND_DOCUMENT
            ? HouseholdAccess::can($uid, $section, HouseholdAccess::ACTION_EDIT)
            : true;
        View::render('app.assets', [
            'title' => $title,
            'kind' => $kind,
            'basePath' => $basePath,
            'createPath' => $this->folderHref($basePath . '/carica', $folderId),
            'folderCreatePath' => $this->folderHref($basePath . '/cartelle/nuova', $folderId),
            'items' => $pageItems,
            'folders' => $folders,
            'folderId' => $folderId,
            'folderBreadcrumb' => $folderId !== null
                ? CompanyAssetFolder::breadcrumb($folderId, $hid, $kind)
                : [],
            'folderOptions' => CompanyAssetFolder::optionsTree($hid, $kind),
            'folderCounts' => CompanyAssetFolder::contentCounts(
                $hid,
                $kind,
                array_map(static fn (array $row): int => (int) ($row['id'] ?? 0), $folders)
            ),
            'canManageFolders' => $canManageFolders,
            'libraryMode' => false,
            'members' => $members,
            'currentUserId' => $uid,
            'canEditShared' => HouseholdAccess::can($uid, $section, HouseholdAccess::ACTION_EDIT),
            'listOnly' => $listOnly,
            'q' => $q,
            'shareFilter' => $share,
            'typeFilter' => '',
            'sourceFilter' => '',
            'fileTypes' => [],
            'sourceLabels' => [],
            'defaultShareMode' => $kind === CompanyAsset::KIND_DOCUMENT ? 'company' : 'private',
            'perPage' => $perPage,
            'page' => $page,
            'totalPages' => $totalPages,
            'totalRows' => $totalRows,
            'readNotices' => $notices,
            'readersByAsset' => $readersByAsset,
        ], 'app');
    }

    private function store(Request $request, string $kind, string $section, string $redirect): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        if ($kind === CompanyAsset::KIND_DOCUMENT) {
            HouseholdAccess::require($uid, 'documents', HouseholdAccess::ACTION_EDIT, $redirect);
        }
        $file = $request->file('asset');
        if ($file === null) {
            Session::flash('error', 'Seleziona un file da caricare.');
            Response::redirect($kind === CompanyAsset::KIND_DOCUMENT ? '/app/documenti/carica' : $redirect);
        }
        try {
            StorageQuota::assertCanStore($uid, (int) ($file['size'] ?? 0));
            $uploaded = Uploader::document($file, $kind === CompanyAsset::KIND_DOCUMENT ? 'documents' : 'files');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect($kind === CompanyAsset::KIND_DOCUMENT ? '/app/documenti/carica' : $redirect);
        }
        $title = mb_substr(trim($request->string('title')), 0, 200);
        if ($title === '') {
            $title = pathinfo($uploaded['original'], PATHINFO_FILENAME) ?: $uploaded['original'];
        }
        $defaultShare = $kind === CompanyAsset::KIND_DOCUMENT ? 'company' : 'private';
        [$shareMode, $shareIds] = $this->sharePayload($request, $uid, $section, $defaultShare);
        $meta = $kind === CompanyAsset::KIND_DOCUMENT ? $this->documentMeta($request) : [
            'supplier' => '',
            'category' => '',
            'cost_center' => '',
            'description' => '',
            'invoice_number' => '',
            'document_date' => null,
            'currency' => 'EUR',
            'expires_on' => null,
            'remind_expiry' => 0,
        ];
        $fileType = '';
        if ($kind === CompanyAsset::KIND_FILE) {
            $fileType = $this->normalizeFileType($request->string('file_type'), $hid);
        }
        $folderId = $this->resolveFolderIdFromInput($request, $hid, $kind);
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
            'file_type' => $fileType,
            'folder_id' => $folderId,
            'deadline_id' => null,
            ...$meta,
        ]);
        if ($shareMode === 'selected') {
            CompanyAsset::replaceShares($id, $shareIds);
        }
        if ($kind === CompanyAsset::KIND_DOCUMENT) {
            $this->syncDocumentDeadline($id, $uid, $title, $shareMode, $meta);
        }
        $this->flashInFolder('Caricamento completato', $redirect, $folderId, $hid, $kind);
        Response::redirect($this->folderHref($redirect, $folderId));
    }

    private function updateShare(Request $request, string $section, string $redirect): void
    {
        $uid = Auth::userId();
        $id = (int) $request->param('id');
        $owned = CompanyAsset::findManageableAsset($id, $uid);
        $defaultShare = (string) ($owned['kind'] ?? '') === CompanyAsset::KIND_DOCUMENT ? 'company' : 'private';
        [$shareMode, $shareIds] = $this->sharePayload($request, $uid, $section, $defaultShare);
        $title = mb_substr(trim($request->string('title')), 0, 200);
        $data = ['share_mode' => $shareMode];
        if ($title !== '') {
            $data['title'] = $title;
        } else {
            $title = (string) ($owned['title'] ?? $owned['original_name'] ?? 'Documento');
        }
        $meta = [];
        if ((string) ($owned['kind'] ?? '') === CompanyAsset::KIND_DOCUMENT) {
            $meta = $this->documentMeta($request);
            $data = [...$data, ...$meta];
        }
        $hid = Household::ensure($uid);
        $kind = (string) ($owned['kind'] ?? '');
        if ($kind === CompanyAsset::KIND_FILE) {
            $data['file_type'] = $this->normalizeFileType($request->string('file_type'), $hid);
        }
        if ($kind === CompanyAsset::KIND_DOCUMENT || $kind === CompanyAsset::KIND_FILE) {
            $data['folder_id'] = $this->resolveFolderIdFromInput($request, $hid, $kind);
        }
        CompanyAsset::updateById($id, $data);
        if ($shareMode === 'selected') {
            CompanyAsset::replaceShares($id, $shareIds);
        } else {
            CompanyAsset::replaceShares($id, []);
        }
        if ($kind === CompanyAsset::KIND_DOCUMENT) {
            $fresh = CompanyAsset::findManageableAsset($id, $uid);
            $this->syncDocumentDeadline(
                $id,
                $uid,
                $title,
                $shareMode,
                [
                    'expires_on' => $fresh['expires_on'] ?? null,
                    'remind_expiry' => (int) ($fresh['remind_expiry'] ?? 0),
                    'description' => (string) ($fresh['description'] ?? ''),
                    'supplier' => (string) ($fresh['supplier'] ?? ''),
                    'cost_center' => (string) ($fresh['cost_center'] ?? ''),
                ],
                (int) ($owned['deadline_id'] ?? 0)
            );
        }
        $folderId = isset($data['folder_id']) && $data['folder_id'] !== null ? (int) $data['folder_id'] : null;
        $this->flashInFolder(
            $kind === CompanyAsset::KIND_FILE ? 'File aggiornato' : 'Documento aggiornato',
            $redirect,
            $folderId,
            $hid,
            $kind
        );
        Response::redirect($this->folderHref($redirect, $folderId));
    }

    private function destroy(Request $request, string $section, string $redirect): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        $folderId = null;
        $kind = '';
        try {
            $id = (int) $request->param('id');
            $owned = CompanyAsset::findManageableAsset($id, $uid);
            $kind = (string) ($owned['kind'] ?? '');
            $folderId = isset($owned['folder_id']) && $owned['folder_id'] !== null && (int) $owned['folder_id'] > 0
                ? (int) $owned['folder_id']
                : null;
            if ($kind === CompanyAsset::KIND_FILE) {
                \App\Services\Trash::discardCompanyAsset($owned, $uid);
                $this->flashInFolder('File spostato nel cestino', $redirect, $folderId, $hid, $kind);
            } else {
                $deadlineId = (int) ($owned['deadline_id'] ?? 0);
                CompanyAsset::deleteWithShares($id, $uid);
                if ($deadlineId > 0) {
                    $this->deleteLinkedDeadline($deadlineId, $uid);
                }
                $this->flashInFolder('Documento eliminato', $redirect, $folderId, $hid, CompanyAsset::KIND_DOCUMENT);
            }
        } catch (\App\Core\HttpFlowException $e) {
            throw $e;
        } catch (\Throwable) {
            Session::flash('error', 'File non trovato.');
            Response::redirect($redirect);
        }
        Response::redirect($this->folderHref($redirect, $folderId));
    }

    /**
     * @param array<string, mixed> $meta
     */
    private function syncDocumentDeadline(
        int $assetId,
        int $userId,
        string $title,
        string $shareMode,
        array $meta,
        int $existingDeadlineId = 0
    ): void {
        $row = \App\Core\Database::fetch('SELECT * FROM company_assets WHERE id = ? LIMIT 1', [$assetId]);
        if ($row === null || !HouseholdAccess::canEditAsset($userId, $row)) {
            return;
        }
        $assetOwnerId = (int) ($row['user_id'] ?? $userId);
        $deadlineId = $existingDeadlineId > 0
            ? $existingDeadlineId
            : (int) ($row['deadline_id'] ?? 0);
        $remind = (int) ($meta['remind_expiry'] ?? $row['remind_expiry'] ?? 0) === 1;
        $expiresOn = (string) ($meta['expires_on'] ?? $row['expires_on'] ?? '');
        if ($expiresOn !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiresOn) !== 1) {
            $expiresOn = '';
        }

        if (!$remind || $expiresOn === '') {
            if ($deadlineId > 0) {
                $this->deleteLinkedDeadline($deadlineId, $userId, $assetOwnerId);
                CompanyAsset::updateById($assetId, ['deadline_id' => null]);
            }

            return;
        }

        $deadlineTitle = 'Documento: ' . ($title !== '' ? $title : 'aziendale');
        $bits = array_filter([
            trim((string) ($meta['supplier'] ?? $row['supplier'] ?? '')),
            trim((string) ($meta['description'] ?? $row['description'] ?? '')),
        ], static fn (string $v): bool => $v !== '');
        $description = $bits !== [] ? implode(' · ', $bits) : 'Scadenza da documento aziendale';
        $shared = $shareMode === 'company' || $shareMode === 'selected' ? 1 : 0;
        $payload = [
            'title' => mb_substr($deadlineTitle, 0, 200),
            'description' => mb_substr($description, 0, 2000),
            'due_on' => $expiresOn,
            'amount' => null,
            'color' => '#C45C26',
            'is_active' => 1,
            'alert_muted' => 0,
            'shared_with_family' => $shared,
            'remind_before_minutes' => 0,
            'remind_all_day' => 1,
            'payment_method' => '',
            'recipient' => mb_substr((string) ($meta['supplier'] ?? $row['supplier'] ?? ''), 0, 200),
            'recipient_type' => 'altro',
            'cost_center' => mb_substr((string) ($meta['cost_center'] ?? $row['cost_center'] ?? ''), 0, 120),
            'payer_mode' => 'self',
            'payer_user_id' => null,
            'payer_other' => '',
            'is_completed' => 0,
            'prevent_auto_complete' => 0,
            'is_archived' => 0,
        ];

        if ($deadlineId > 0) {
            $existing = Deadline::owned($deadlineId, $assetOwnerId);
            if ($existing === null && HouseholdAccess::isPrincipalOf($userId, $assetOwnerId)) {
                $existing = \App\Core\Database::fetch('SELECT * FROM deadlines WHERE id = ? LIMIT 1', [$deadlineId]);
                if ($existing !== null && (int) ($existing['user_id'] ?? 0) !== $assetOwnerId) {
                    $existing = null;
                }
            }
            if ($existing !== null) {
                Deadline::updateById($deadlineId, $payload);
                if ((int) ($row['deadline_id'] ?? 0) !== $deadlineId) {
                    CompanyAsset::updateById($assetId, ['deadline_id' => $deadlineId]);
                }

                return;
            }
        }

        $newId = Deadline::create([
            'user_id' => $assetOwnerId,
            ...$payload,
        ]);
        CompanyAsset::updateById($assetId, ['deadline_id' => $newId]);
    }

    private function deleteLinkedDeadline(int $deadlineId, int $actorId, ?int $assetOwnerId = null): void
    {
        if ($deadlineId < 1) {
            return;
        }
        $ownerId = $assetOwnerId ?? $actorId;
        $row = Deadline::owned($deadlineId, $ownerId);
        if ($row === null && HouseholdAccess::isPrincipalOf($actorId, $ownerId)) {
            $row = \App\Core\Database::fetch('SELECT * FROM deadlines WHERE id = ? LIMIT 1', [$deadlineId]);
            if ($row !== null && (int) ($row['user_id'] ?? 0) !== $ownerId) {
                $row = null;
            }
        }
        if ($row === null) {
            return;
        }
        try {
            \App\Services\Trash::discardDeadline($row, $actorId);
        } catch (\App\Core\HttpFlowException $e) {
            throw $e;
        } catch (\Throwable) {
            Deadline::deleteManageable($deadlineId, $actorId, 'deadlines');
        }
    }

    private function normalizeFileType(string $raw, int $householdId): string
    {
        $key = mb_substr(trim($raw), 0, 80);
        if ($key === '') {
            return '';
        }
        $options = file_types($householdId);

        return array_key_exists($key, $options) ? $key : '';
    }

    /**
     * @return array{
     *   supplier:string,
     *   category:string,
     *   cost_center:string,
     *   description:string,
     *   invoice_number:string,
     *   document_date:?string,
     *   currency:string,
     *   expires_on:?string,
     *   remind_expiry:int
     * }
     */
    private function documentMeta(Request $request): array
    {
        $date = trim($request->string('document_date'));
        if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            $date = '';
        }
        $expires = trim($request->string('expires_on'));
        if ($expires !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $expires) !== 1) {
            $expires = '';
        }
        $currency = strtoupper(mb_substr(trim($request->string('currency', 'EUR')), 0, 8));
        if (!array_key_exists($currency, document_currencies())) {
            $currency = 'EUR';
        }
        // Checkbox: presente = 1, assente = 0. Default checked sul form nuovo.
        $remind = $request->input('remind_expiry') !== null && $request->input('remind_expiry') !== ''
            ? 1
            : 0;

        return [
            'supplier' => mb_substr(trim($request->string('supplier')), 0, 200),
            'category' => mb_substr(trim($request->string('category')), 0, 160),
            'cost_center' => mb_substr(trim($request->string('cost_center')), 0, 120),
            'description' => mb_substr(trim($request->string('description')), 0, 2000),
            'invoice_number' => mb_substr(trim($request->string('invoice_number')), 0, 80),
            'document_date' => $date !== '' ? $date : null,
            'currency' => $currency,
            'expires_on' => $expires !== '' ? $expires : null,
            'remind_expiry' => $remind,
            'job_id' => \App\Models\Job::idForHousehold($request->int('job_id'), Auth::userId()),
        ];
    }

    /**
     * @return array{0:string,1:list<int>}
     */
    private function sharePayload(Request $request, int $uid, string $section, string $default = 'private'): array
    {
        $mode = $request->string('share_mode', $default);
        if ($mode === '') {
            $mode = $default;
        }
        if (!in_array($mode, ['private', 'company', 'selected'], true)) {
            $mode = $default;
        }
        if ($mode !== 'private' && !HouseholdAccess::can($uid, $section, HouseholdAccess::ACTION_EDIT)) {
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

    private function moveAsset(Request $request, string $kind, string $section, string $redirect): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        if ($kind === CompanyAsset::KIND_DOCUMENT) {
            HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_EDIT, $redirect);
        }
        $id = (int) $request->param('id');
        try {
            $owned = CompanyAsset::findManageableAsset($id, $uid);
        } catch (\Throwable) {
            Session::flash('error', $kind === CompanyAsset::KIND_DOCUMENT ? 'Documento non trovato.' : 'File non trovato.');
            Response::redirect($redirect);
        }
        if ((string) ($owned['kind'] ?? '') !== $kind || (int) ($owned['household_id'] ?? 0) !== $hid) {
            Session::flash('error', 'Operazione non consentita.');
            Response::redirect($redirect);
        }
        $fromFolder = isset($owned['folder_id']) && $owned['folder_id'] !== null && (int) $owned['folder_id'] > 0
            ? (int) $owned['folder_id']
            : null;
        $folderId = $this->resolveFolderIdFromInput($request, $hid, $kind, 'folder_id');
        if (!CompanyAssetFolder::isValidParent($folderId, $hid, $kind)) {
            Session::flash('error', 'Cartella di destinazione non valida.');
            Response::redirect($this->folderHref($redirect, $fromFolder));
        }
        CompanyAsset::updateById($id, ['folder_id' => $folderId]);
        $this->flashInFolder(
            $kind === CompanyAsset::KIND_DOCUMENT ? 'Documento spostato' : 'File spostato',
            $redirect,
            $folderId,
            $hid,
            $kind
        );
        Response::redirect($this->folderHref($redirect, $folderId));
    }

    private function bulkAssets(Request $request, string $kind, string $section, string $redirect): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        if ($kind === CompanyAsset::KIND_DOCUMENT) {
            HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_EDIT, $redirect);
        }
        $currentFolder = $this->resolveFolderId($request, $hid, $kind);
        $azione = mb_substr($request->string('azione'), 0, 40);
        $rawIds = $request->input('ids');
        $ids = [];
        if (is_array($rawIds)) {
            foreach ($rawIds as $value) {
                $id = (int) $value;
                if ($id > 0) {
                    $ids[] = $id;
                }
            }
        }
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            Session::flash('error', 'Seleziona almeno un elemento.');
            Response::redirect($this->folderHref($redirect, $currentFolder));
        }
        if ($azione === 'sposta') {
            $dest = $this->resolveFolderIdFromInput($request, $hid, $kind, 'folder_id');
            if (!CompanyAssetFolder::isValidParent($dest, $hid, $kind)) {
                Session::flash('error', 'Cartella di destinazione non valida.');
                Response::redirect($this->folderHref($redirect, $currentFolder));
            }
            $moved = 0;
            foreach ($ids as $id) {
                try {
                    $owned = CompanyAsset::findManageableAsset($id, $uid);
                } catch (\Throwable) {
                    continue;
                }
                if ((string) ($owned['kind'] ?? '') !== $kind || (int) ($owned['household_id'] ?? 0) !== $hid) {
                    continue;
                }
                CompanyAsset::updateById($id, ['folder_id' => $dest]);
                $moved++;
            }
            if ($moved < 1) {
                Session::flash('error', 'Nessun elemento spostato.');
                Response::redirect($this->folderHref($redirect, $currentFolder));
            }
            $this->flashInFolder(
                $moved === 1 ? '1 elemento spostato' : ($moved . ' elementi spostati'),
                $redirect,
                $dest,
                $hid,
                $kind
            );
            Response::redirect($this->folderHref($redirect, $dest));
        }
        if ($azione === 'elimina') {
            $deleted = 0;
            foreach ($ids as $id) {
                try {
                    $owned = CompanyAsset::findManageableAsset($id, $uid);
                    if ((string) ($owned['kind'] ?? '') !== $kind || (int) ($owned['household_id'] ?? 0) !== $hid) {
                        continue;
                    }
                    if ($kind === CompanyAsset::KIND_FILE) {
                        \App\Services\Trash::discardCompanyAsset($owned, $uid);
                    } else {
                        $deadlineId = (int) ($owned['deadline_id'] ?? 0);
                        CompanyAsset::deleteWithShares($id, $uid);
                        if ($deadlineId > 0) {
                            $this->deleteLinkedDeadline($deadlineId, $uid);
                        }
                    }
                    $deleted++;
                } catch (\App\Core\HttpFlowException $e) {
                    // Solo abort "non trovato" su singolo id: non interrompere il massivo.
                    if ($e->kind === 'abort') {
                        continue;
                    }
                    throw $e;
                } catch (\Throwable) {
                    continue;
                }
            }
            if ($deleted < 1) {
                Session::flash('error', 'Nessun elemento eliminato.');
                Response::redirect($this->folderHref($redirect, $currentFolder));
            }
            $baseMsg = $kind === CompanyAsset::KIND_FILE
                ? ($deleted === 1 ? '1 file spostato nel cestino' : ($deleted . ' file spostati nel cestino'))
                : ($deleted === 1 ? '1 documento eliminato' : ($deleted . ' documenti eliminati'));
            $this->flashInFolder($baseMsg, $redirect, $currentFolder, $hid, $kind);
            Response::redirect($this->folderHref($redirect, $currentFolder));
        }
        Session::flash('error', 'Azione non valida.');
        Response::redirect($this->folderHref($redirect, $currentFolder));
    }

    private function storeFolder(Request $request, string $kind, string $section, string $redirect): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        $this->requireFolderManage($uid, $kind, $section, $redirect);
        $formPath = $redirect . '/cartelle/nuova';
        $name = CompanyAssetFolder::normalizeName($request->string('name'));
        $parentId = $this->resolveFolderIdFromInput($request, $hid, $kind, 'parent_id');
        if ($name === '') {
            Session::flash('error', 'Indica un nome per la cartella.');
            Response::redirect($this->folderHref($formPath, $parentId));
        }
        if (!CompanyAssetFolder::isValidParent($parentId, $hid, $kind)) {
            Session::flash('error', 'Cartella superiore non valida.');
            Response::redirect($formPath);
        }
        CompanyAssetFolder::create([
            'household_id' => $hid,
            'user_id' => $uid,
            'kind' => $kind,
            'parent_id' => $parentId,
            'name' => $name,
        ]);
        $this->flashInFolder('Cartella creata', $redirect, $parentId, $hid, $kind);
        Response::redirect($this->folderHref($redirect, $parentId));
    }

    private function updateFolder(Request $request, string $kind, string $section, string $redirect): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        $this->requireFolderManage($uid, $kind, $section, $redirect);
        $id = (int) $request->param('id');
        $folder = CompanyAssetFolder::findInHousehold($id, $hid, $kind);
        if ($folder === null) {
            Session::flash('error', 'Cartella non trovata.');
            Response::redirect($redirect);
        }
        $name = CompanyAssetFolder::normalizeName($request->string('name'));
        if ($name === '') {
            Session::flash('error', 'Indica un nome per la cartella.');
            Response::redirect($this->folderHref($redirect, $id));
        }
        $parentRaw = $request->input('parent_id');
        $parentId = ((string) ($folder['parent_id'] ?? '') !== '' && (int) $folder['parent_id'] > 0)
            ? (int) $folder['parent_id']
            : null;
        if ($parentRaw !== null && $parentRaw !== '') {
            $parentId = $this->resolveFolderIdFromInput($request, $hid, $kind, 'parent_id');
            if (!CompanyAssetFolder::isValidParent($parentId, $hid, $kind, $id)) {
                Session::flash('error', 'Non puoi spostare una cartella dentro se stessa o in una sottocartella.');
                Response::redirect($this->folderHref($redirect, $id));
            }
        }
        CompanyAssetFolder::updateById($id, [
            'name' => $name,
            'parent_id' => $parentId,
        ]);
        $this->flashInFolder('Cartella aggiornata', $redirect, $parentId, $hid, $kind);
        Response::redirect($this->folderHref($redirect, $parentId));
    }

    private function destroyFolder(Request $request, string $kind, string $section, string $redirect): void
    {
        $uid = Auth::userId();
        $hid = Household::ensure($uid);
        $this->requireFolderManage($uid, $kind, $section, $redirect);
        $id = (int) $request->param('id');
        try {
            $result = CompanyAssetFolder::deleteMovingContents($id, $hid, $kind);
        } catch (\Throwable) {
            Session::flash('error', 'Cartella non trovata.');
            Response::redirect($redirect);
        }
        $parentId = isset($result['parent_id']) && $result['parent_id'] !== null && (int) $result['parent_id'] > 0
            ? (int) $result['parent_id']
            : null;
        $this->flashInFolder(
            'Cartella eliminata. Il contenuto è stato spostato nella cartella superiore',
            $redirect,
            $parentId,
            $hid,
            $kind
        );
        Response::redirect($this->folderHref($redirect, $parentId));
    }

    private function requireFolderManage(int $uid, string $kind, string $section, string $redirect): void
    {
        if ($kind === CompanyAsset::KIND_DOCUMENT) {
            HouseholdAccess::require($uid, $section, HouseholdAccess::ACTION_EDIT, $redirect);
        }
    }

    private function resolveFolderId(Request $request, int $householdId, string $kind): ?int
    {
        $raw = $request->input('cartella');
        if ($raw === null || $raw === '' || (int) $raw < 1) {
            return null;
        }
        $id = (int) $raw;
        $folder = CompanyAssetFolder::findInHousehold($id, $householdId, $kind);

        return $folder !== null ? $id : null;
    }

    private function resolveFolderIdFromInput(
        Request $request,
        int $householdId,
        string $kind,
        string $field = 'folder_id'
    ): ?int {
        $raw = $request->input($field);
        if ($raw === null || $raw === '' || (string) $raw === '0') {
            return null;
        }
        $id = (int) $raw;
        if ($id < 1) {
            return null;
        }
        $folder = CompanyAssetFolder::findInHousehold($id, $householdId, $kind);

        return $folder !== null ? $id : null;
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    private function filterItemsByFolder(array $items, ?int $folderId, bool $libraryMode): array
    {
        return array_values(array_filter($items, static function (array $row) use ($folderId, $libraryMode): bool {
            $rowFolder = null;
            if (array_key_exists('folder_id', $row) && $row['folder_id'] !== null && (int) $row['folder_id'] > 0) {
                $rowFolder = (int) $row['folder_id'];
            } elseif ($libraryMode && is_array($row['raw'] ?? null)) {
                $rawFolder = $row['raw']['folder_id'] ?? null;
                if ($rawFolder !== null && (int) $rawFolder > 0) {
                    $rowFolder = (int) $rawFolder;
                }
            }
            if ($folderId === null) {
                // In radice restano anche allegati da altre sezioni (senza folder_id).
                return $rowFolder === null;
            }
            if ($libraryMode && empty($row['manageable']) && ($row['asset_id'] ?? null) === null) {
                return false;
            }

            return $rowFolder === $folderId;
        }));
    }

    private function folderHref(string $basePath, ?int $folderId): string
    {
        if ($folderId === null || $folderId < 1) {
            return $basePath;
        }
        $sep = str_contains($basePath, '?') ? '&' : '?';

        return $basePath . $sep . 'cartella=' . $folderId;
    }

    private function folderLabel(?int $folderId, int $householdId, string $kind): string
    {
        if ($folderId === null || $folderId < 1) {
            return 'Radice';
        }
        $folder = CompanyAssetFolder::findInHousehold($folderId, $householdId, $kind);

        return $folder !== null ? (string) ($folder['name'] ?? 'Cartella') : 'Radice';
    }

    private function flashInFolder(
        string $baseMessage,
        string $listPath,
        ?int $folderId,
        int $householdId,
        string $kind
    ): void {
        $label = $this->folderLabel($folderId, $householdId, $kind);
        $message = rtrim($baseMessage, ". \t\n\r\0\x0B");
        Session::flash('success', $message . ' in «' . $label . '».');
        if ($folderId !== null && $folderId > 0) {
            Session::flash('success_link', [
                'href' => $listPath,
                'label' => 'Vai alla radice',
            ]);
        }
    }
}
