<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Request;
use App\Core\Session;
use App\Core\Uploader;
use App\Models\CompanyAsset;
use App\Models\Household;
use App\Models\HouseholdAccess;

/**
 * Upload allegati per scadenze ed eventi, stesso flusso di schede/movimenti:
 * quota, Uploader::document, copia in Files.
 */
final class RecordAttachments
{
    public const MAX_BYTES = 10485760;

    /**
     * @param callable(int,int,array{path:string,mime:string,size:int,original:string}):int $add
     */
    public static function storeUploaded(
        Request $request,
        int $recordId,
        int $userId,
        string $directory,
        callable $add,
        bool $shared,
        string $category,
        string $descriptionPrefix
    ): void {
        foreach (self::uploadedFiles($request, 'attachments') as $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            try {
                StorageQuota::assertCanStore($userId, (int) ($file['size'] ?? 0));
                $stored = Uploader::document($file, $directory, self::MAX_BYTES);
                $add($recordId, $userId, $stored);
                self::mirrorToFiles($userId, $stored, $shared, $category, $descriptionPrefix . $recordId);
            } catch (\RuntimeException $e) {
                Session::flash('warn', $e->getMessage());
            }
        }
    }

    /** @param array{path:string,mime:string,size:int,original:string} $stored */
    private static function mirrorToFiles(
        int $userId,
        array $stored,
        bool $shared,
        string $category,
        string $description
    ): void {
        $sourcePath = (string) ($stored['path'] ?? '');
        if ($sourcePath === '' || !str_starts_with($sourcePath, '/uploads/')) {
            return;
        }
        $sourceFull = App::path('public' . $sourcePath);
        if (!is_file($sourceFull)) {
            return;
        }
        $ext = pathinfo($sourceFull, PATHINFO_EXTENSION);
        $dir = App::path('public/uploads/files');
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $name = bin2hex(random_bytes(12)) . ($ext !== '' ? '.' . $ext : '');
        $destFull = $dir . DIRECTORY_SEPARATOR . $name;
        if (!@copy($sourceFull, $destFull)) {
            return;
        }
        $hid = Household::ensure($userId);
        $title = mb_substr((string) ($stored['original'] ?? $category), 0, 200);
        CompanyAsset::create([
            'user_id' => $userId,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_FILE,
            'title' => $title !== '' ? $title : $category,
            'original_name' => mb_substr((string) ($stored['original'] ?? ''), 0, 240),
            'path' => '/uploads/files/' . $name,
            'mime' => mb_substr((string) ($stored['mime'] ?? ''), 0, 120),
            'size_bytes' => (int) ($stored['size'] ?? 0),
            'share_mode' => $shared && HouseholdAccess::can($userId, 'files', HouseholdAccess::ACTION_EDIT) ? 'company' : 'private',
            'supplier' => '',
            'category' => $category,
            'cost_center' => '',
            'description' => $description,
            'invoice_number' => '',
            'document_date' => date('Y-m-d'),
            'currency' => 'EUR',
        ]);
    }

    /** @return list<array<string, mixed>> */
    public static function uploadedFiles(Request $request, string $key): array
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

    public static function unlinkUpload(string $path): void
    {
        if (!str_starts_with($path, '/uploads/')) {
            return;
        }
        $full = App::path('public' . $path);
        $real = realpath($full);
        $root = realpath(App::path('public/uploads'));
        if ($real === false || $root === false || !is_file($real) || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
            return;
        }
        @unlink($real);
    }
}
