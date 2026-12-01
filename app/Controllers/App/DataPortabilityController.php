<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\UserDataPortability;

final class DataPortabilityController
{
    public function show(Request $request): void
    {
        $previewHint = $request->string('sezione', $request->string('tab'));
        $query = array_filter([
            'tab' => 'dati',
            'sezione' => in_array($previewHint, ['esporta', 'importa', 'cancella'], true) ? $previewHint : null,
        ], static fn ($v) => $v !== null && $v !== '');
        Response::redirect('/app/azienda?' . http_build_query($query));
    }

    /** Dati per il tab Azienda → I miei dati. */
    public static function panelData(Request $request): array
    {
        $userId = Auth::userId();
        UserDataPortability::cleanup($userId);
        $controller = new self();
        $preview = $controller->preview($userId);
        $requested = $request->string('sezione', $request->string('tab'));
        if ($requested === 'dati') {
            $requested = '';
        }

        return [
            'sections' => UserDataPortability::sections(),
            'preview' => $preview,
            'dataTab' => $controller->tab($requested, $preview !== null),
        ];
    }

    public static function redirectUrl(string $sezione = 'esporta'): string
    {
        if (!in_array($sezione, ['esporta', 'importa', 'cancella'], true)) {
            $sezione = 'esporta';
        }

        return '/app/azienda?tab=dati&sezione=' . rawurlencode($sezione);
    }

    public function export(Request $request): void
    {
        $keys = $this->selected($request);
        $familyplanCompatible = $request->bool('familyplan_compatible');
        if ($keys === [] && !$familyplanCompatible) {
            Session::flash('error', 'Seleziona almeno una sezione da esportare.');
            Response::redirect(self::redirectUrl('esporta'));
        }
        try {
            $document = UserDataPortability::export(Auth::userId(), $keys, $familyplanCompatible);
            $body = UserDataPortability::toJson($document);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect(self::redirectUrl('esporta'));
        }
        $filename = $familyplanCompatible
            ? 'familyplan-dati-da-bizplan-' . date('Ymd-His') . '.json'
            : 'bizplan-dati-' . date('Y-m-d') . '.json';
        Response::download($body, $filename, 'application/json; charset=UTF-8');
    }

    public function stage(Request $request): void
    {
        $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        $postMax = self::iniBytes((string) ini_get('post_max_size'));
        if ($length > 0 && $postMax > 0 && $length > $postMax) {
            Session::flash('error', 'Il file è troppo grande per PHP. Alza upload_max_filesize e post_max_size (consigliati 64M), poi riprova.');
            Response::redirect(self::redirectUrl('importa'));
        }
        $file = $request->file('backup');
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            Session::flash('error', 'Il file è troppo grande per PHP. Alza upload_max_filesize e post_max_size (consigliati 64M), poi riprova.');
            Response::redirect(self::redirectUrl('importa'));
        }
        if ($file === null || $error !== UPLOAD_ERR_OK) {
            Session::flash('error', 'Seleziona il file JSON esportato da BizPlan (o da FamilyPlan con flag Compatibile con BizPlan).');
            Response::redirect(self::redirectUrl('importa'));
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size < 2 || $size > UserDataPortability::MAX_UPLOAD_BYTES) {
            Session::flash('error', 'Il file deve essere un JSON BizPlan/FamilyPlan-compatibile, al massimo 32 MB.');
            Response::redirect(self::redirectUrl('importa'));
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            Session::flash('error', 'Caricamento non riuscito. Riprova.');
            Response::redirect(self::redirectUrl('importa'));
        }
        $raw = file_get_contents($tmp);
        if ($raw === false) {
            Session::flash('error', 'Impossibile leggere il file.');
            Response::redirect(self::redirectUrl('importa'));
        }
        try {
            $token = UserDataPortability::stage(Auth::userId(), $raw);
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect(self::redirectUrl('importa'));
        }
        Session::set('data_import_token', $token);
        Session::flash('success', 'File letto. Scegli cosa importare.');
        Response::redirect(self::redirectUrl('importa'));
    }

    public function import(Request $request): void
    {
        $userId = Auth::userId();
        $token = $request->string('token');
        $saved = (string) Session::get('data_import_token', '');
        if ($saved === '' || !hash_equals($saved, $token)) {
            Session::flash('error', 'Ricarica il file: la lettura è scaduta.');
            Response::redirect(self::redirectUrl('importa'));
        }
        $mode = $request->string('mode') === 'replace' ? 'replace' : 'add';
        if ($mode === 'replace' && !$request->bool('confirm_replace')) {
            Session::flash('error', 'Per sostituire, conferma che i dati già presenti nelle sezioni scelte si possono cancellare.');
            Response::redirect(self::redirectUrl('importa'));
        }
        $keys = $this->selected($request);
        try {
            $document = UserDataPortability::readStaged($userId, $token);
            $result = UserDataPortability::import($userId, $document, $keys, $mode);
            UserDataPortability::discard($userId, $token);
            Session::forget('data_import_token');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect(self::redirectUrl('importa'));
        } catch (\Throwable) {
            Session::flash('error', 'Importazione non riuscita. Nessun dato è stato modificato.');
            Response::redirect(self::redirectUrl('importa'));
        }
        Session::flash('success', self::successMessage($result));
        if ($result['warnings'] !== []) {
            Session::flash('warn', implode(' ', array_slice($result['warnings'], 0, 8)));
        }
        Response::redirect(self::redirectUrl('importa'));
    }

    public function cancel(Request $request): void
    {
        $userId = Auth::userId();
        $token = (string) Session::get('data_import_token', '');
        if ($token !== '') {
            try {
                UserDataPortability::discard($userId, $token);
            } catch (\RuntimeException) {
            }
        }
        Session::forget('data_import_token');
        Session::flash('success', 'Importazione annullata. Nessun dato è stato modificato.');
        Response::redirect(self::redirectUrl('importa'));
    }

    public function wipe(Request $request): void
    {
        if (!$request->bool('confirm_wipe')) {
            Session::flash('error', 'Conferma di voler eliminare i dati aziendali.');
            Response::redirect(self::redirectUrl('cancella'));
        }
        $confirm = strtoupper(trim($request->string('confirm_text')));
        if ($confirm !== 'CANCELLA') {
            Session::flash('error', 'Per eliminare, scrivi CANCELLA nel campo di conferma.');
            Response::redirect(self::redirectUrl('cancella'));
        }
        try {
            UserDataPortability::wipeOperational(Auth::userId());
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            Response::redirect(self::redirectUrl('cancella'));
        } catch (\Throwable) {
            Session::flash('error', 'Cancellazione non riuscita. Nessun dato è stato modificato.');
            Response::redirect(self::redirectUrl('cancella'));
        }
        Session::flash('success', 'Dati aziendali eliminati. Il tuo account utente è rimasto attivo.');
        Response::redirect(self::redirectUrl('cancella'));
    }

    private function tab(string $requested, bool $hasPreview): string
    {
        if ($requested === 'cancella') {
            return 'cancella';
        }
        if ($requested === 'importa' || $requested === 'esporta') {
            return $requested;
        }

        return $hasPreview ? 'importa' : 'esporta';
    }

    /** @return array{sections: array<string, array{label:string, hint:string, count:int}>, notes: list<string>, exported_at: string, token: string}|null */
    private function preview(int $userId): ?array
    {
        $token = (string) Session::get('data_import_token', '');
        if ($token === '') {
            return null;
        }
        try {
            $document = UserDataPortability::readStaged($userId, $token);
        } catch (\RuntimeException) {
            Session::forget('data_import_token');

            return null;
        }
        $summary = UserDataPortability::summarize($document);
        $summary['token'] = $token;

        return $summary;
    }

    /** @return list<string> */
    private function selected(Request $request): array
    {
        $raw = $request->input('sections');
        if (!is_array($raw)) {
            return [];
        }
        $keys = [];
        foreach ($raw as $key) {
            if (is_string($key)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /** @param array{imported: array<string, int>, created: array<string, int>, warnings: list<string>} $result */
    private static function successMessage(array $result): string
    {
        $sections = UserDataPortability::sections();
        $bits = [];
        foreach ($result['imported'] as $key => $count) {
            $label = $sections[$key]['label'] ?? $key;
            $bits[] = $key === 'profile' ? 'Profilo aggiornato' : $label . ' (' . $count . ')';
        }
        $message = 'Importazione completata';
        if ($bits !== []) {
            $message .= ': ' . implode(', ', $bits);
        }
        $message .= '.';
        $extra = [];
        foreach ($result['created'] as $key => $count) {
            if ($count < 1) {
                continue;
            }
            $label = mb_strtolower($sections[$key]['label'] ?? $key);
            $extra[] = $count . ' ' . $label;
        }
        if ($extra !== []) {
            $message .= ' Per collegare i dati ho creato anche ' . implode(' e ', $extra) . '.';
        }

        return $message;
    }

    private static function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        $unit = strtolower(substr($value, -1));
        $number = (float) $value;

        return match ($unit) {
            'g' => (int) ($number * 1073741824),
            'm' => (int) ($number * 1048576),
            'k' => (int) ($number * 1024),
            default => (int) $number,
        };
    }
}
