<?php

declare(strict_types=1);

namespace App\Controllers\App;

use App\Core\App;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Uploader;
use App\Core\Validator;
use App\Core\View;
use App\Core\Xlsx;
use App\Models\Account;
use App\Models\Category;
use App\Models\CompanyAsset;
use App\Models\Household;
use App\Models\HouseholdAccess;
use App\Models\Transaction;
use App\Models\User;
use App\Services\StorageQuota;

final class TransactionController
{
    public function index(Request $request): void
    {
        $uid = Auth::userId();
        $ids = HouseholdAccess::visibleMemberIds($uid, 'transactions');
        $categoryNames = Category::namesForUsers($ids);
        $filters = $this->listFilters($request, $uid, $ids, $categoryNames);
        $shared = array_values(array_filter(
            Household::members($uid),
            static fn (array $m): bool => in_array((int) $m['id'], $ids, true)
        ));
        $printQuery = array_filter([
            'type' => $filters['type'] !== '' ? $filters['type'] : null,
            'from' => $filters['from'] !== '' ? $filters['from'] : null,
            'to' => $filters['to'] !== '' ? $filters['to'] : null,
            'user_id' => (int) $filters['user_id'] > 0 ? (string) (int) $filters['user_id'] : null,
            'q' => $filters['q'] !== '' ? $filters['q'] : null,
            'when' => $filters['when'] !== '' ? $filters['when'] : null,
            'categoria' => $filters['category'] !== '' ? $filters['category'] : null,
            'sort' => $filters['sort'] !== 'occurred_on' ? $filters['sort'] : null,
            'dir' => $filters['dir'] !== 'desc' ? $filters['dir'] : null,
            'stampa' => '1',
        ], static fn ($v) => $v !== null && $v !== '');
        if ($request->string('stampa') === '1') {
            View::render('app.transactions-print', [
                'title' => 'Stampa prima nota',
                'items' => Transaction::filtered($ids, $filters, 5000, $uid),
                'filters' => $filters,
                'shared' => $shared,
                'piggyEnabled' => $this->piggyEnabled($uid),
                'today' => date('Y-m-d'),
            ], '');
        }
        $items = Transaction::filtered($ids, $filters, 300, $uid);
        View::render('app.transactions', [
            'title' => 'Prima nota',
            'items' => $items,
            'shared' => $shared,
            'filters' => $filters,
            'categoryNames' => $categoryNames,
            'piggyEnabled' => $this->piggyEnabled($uid),
            'income' => Transaction::sumForUsers($ids, 'income', $filters['from'] ?: '1970-01-01', $filters['to'] ?: '2999-12-31', $uid, $filters['category']),
            'expense' => Transaction::sumForUsers($ids, 'expense', $filters['from'] ?: '1970-01-01', $filters['to'] ?: '2999-12-31', $uid, $filters['category']),
            'printUrl' => '/app/movimenti?' . http_build_query($printQuery),
            'chartSeries' => $this->transactionChartSeries($items),
            'chartStatus' => $this->transactionTypeBreakdown($items),
            'currentUserId' => $uid,
        ], 'app');
    }

    public function export(Request $request): void
    {
        $uid = Auth::userId();
        $ids = HouseholdAccess::visibleMemberIds($uid, 'transactions');
        $categoryNames = Category::namesForUsers($ids);
        $filters = $this->listFilters($request, $uid, $ids, $categoryNames);
        $items = Transaction::filtered($ids, $filters, 5000, $uid);
        $headers = ['Data', 'Tipo', 'Descrizione', 'Categoria', 'Chi', 'Conto', 'Modalità di pagamento', 'Importo', 'Nascosto', 'Previsto'];
        $today = date('Y-m-d');
        $rows = [];
        foreach ($items as $tx) {
            $type = (string) ($tx['type'] ?? '');
            $rows[] = [
                (string) ($tx['occurred_on'] ?? ''),
                movement_label($type),
                (string) ($tx['description'] ?? ''),
                (string) ($tx['category_name'] ?? ''),
                (string) ($tx['owner_name'] ?? ''),
                movement_place($tx),
                payment_method_label((string) ($tx['payment_method'] ?? '')),
                (float) ($tx['amount'] ?? 0),
                (int) ($tx['hide_from_family'] ?? 0) === 1 ? 'Sì' : 'No',
                (($tx['occurred_on'] ?? '') > $today) ? 'Sì' : 'No',
            ];
        }
        $binary = Xlsx::build($headers, $rows, 'Prima nota');
        $filename = 'prima-nota-' . date('Y-m-d') . '.xlsx';
        Response::download(
            $binary,
            $filename,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );
    }

    public function create(Request $request): void
    {
        $uid = Auth::userId();
        $planned = $request->string('prevista') === '1';
        $presetType = $request->string('tipo');
        View::render('app.transaction-form', [
            'title' => $planned ? 'Spesa futura' : 'Nuovo movimento',
            'planned' => $planned,
            'plannedDate' => (new \DateTimeImmutable('first day of next month'))->format('Y-m-d'),
            'presetType' => $presetType,
            'piggyEnabled' => $this->piggyEnabled($uid),
            ...$this->transferChoices($uid),
            'accounts' => Account::forUser($uid),
            'categories' => Category::forUser($uid),
            'attachments' => [],
            'backTo' => $this->backTo($request, $this->movementFallback($presetType)),
        ], 'app');
    }

    /**
     * Apre il form di un nuovo movimento già compilato. Il salvataggio passa da store():
     * l'originale non cambia e gli allegati non vengono copiati.
     */
    public function duplicate(Request $request): void
    {
        $uid = Auth::userId();
        $source = Transaction::findManageable((int) $request->param('id'), $uid, 'transactions', 'Movimento non trovato.');
        $sourceType = (string) ($source['type'] ?? '');
        View::render('app.transaction-form', [
            'title' => 'Duplica movimento',
            'transaction' => $source,
            'duplicating' => true,
            'sourceAttachments' => count(Transaction::attachments((int) $source['id'])),
            'piggyEnabled' => $this->piggyEnabled($uid) || $this->isPiggyType($sourceType),
            ...$this->transferChoices($uid),
            'accounts' => Account::forUser($uid),
            'categories' => Category::forUser($uid),
            'attachments' => [],
            'backTo' => $this->backTo($request, $this->movementFallback($sourceType)),
        ], 'app');
    }

    public function store(Request $request): void
    {
        $uid = Auth::userId();
        $data = $this->payload($request, $uid, $this->piggyEnabled($uid));
        if ($this->isPiggyType((string) $data['type'])) {
            $this->guardPiggy($request, $uid, $data);
        }
        $id = Transaction::create(['user_id' => $uid, ...$data]);
        $this->storeAttachments($request, $id, $uid);
        Session::flash('success', $request->int('duplicate_of') > 0
            ? 'Movimento duplicato: l\'originale non è cambiato.'
            : 'Movimento registrato.');
        Response::redirect($this->afterMovement($request, (string) $data['type']));
    }

    public function piggy(Request $request): void
    {
        $uid = Auth::userId();
        if (!$this->piggyEnabled($uid)) {
            Session::flash('error', 'Attiva Salvadanaio dal profilo per vedere questa pagina.');
            Response::redirect('/app/profilo');
        }
        $ids = Household::memberIds($uid);
        $today = date('Y-m-d');
        $items = Transaction::filtered($ids, ['type' => 'piggy', 'sort' => 'occurred_on', 'dir' => 'desc'], 300, $uid);
        $total = 0.0;
        foreach ($items as $item) {
            if ((string) ($item['occurred_on'] ?? '') > $today) {
                continue;
            }
            $amount = (float) $item['amount'];
            $total += (string) ($item['type'] ?? '') === 'withdrawal' ? -$amount : $amount;
        }
        View::render('app.piggy', [
            'title' => 'Salvadanaio',
            'items' => $items,
            'total' => $total,
            'today' => $today,
        ], 'app');
    }

    public function detail(Request $request): void
    {
        $uid = Auth::userId();
        $transaction = Transaction::findVisible((int) $request->param('id'), $uid);
        $heading = trim((string) ($transaction['description'] ?? ''));
        if ($heading === '') {
            $heading = trim((string) ($transaction['category_name'] ?? ''));
        }
        if ($heading === '') {
            $heading = movement_label((string) ($transaction['type'] ?? ''));
        }
        View::render('app.record-detail', [
            'kind' => 'transaction',
            'heading' => $heading !== '' ? $heading : 'Movimento',
            'record' => $transaction,
            'attachments' => Transaction::attachments((int) $transaction['id']),
            'currentUserId' => $uid,
        ], '');
    }

    public function edit(Request $request): void
    {
        $uid = Auth::userId();
        $transaction = Transaction::findManageable((int) $request->param('id'), $uid, 'transactions', 'Movimento non trovato.');
        $ownerId = (int) ($transaction['user_id'] ?? $uid);
        View::render('app.transaction-form', [
            'title' => 'Modifica movimento',
            'transaction' => $transaction,
            'piggyEnabled' => $this->piggyEnabled($uid),
            ...$this->transferChoices($uid),
            'accounts' => Account::forUser($ownerId),
            'categories' => Category::forUser($ownerId),
            'attachments' => Transaction::attachments((int) $transaction['id']),
            'backTo' => $this->backTo($request, $this->movementFallback((string) ($transaction['type'] ?? ''))),
        ], 'app');
    }

    public function update(Request $request): void
    {
        $uid = Auth::userId();
        $transaction = Transaction::findManageable((int) $request->param('id'), $uid, 'transactions', 'Movimento non trovato.');
        $ownerId = (int) ($transaction['user_id'] ?? $uid);
        $data = $this->payload(
            $request,
            $ownerId,
            $this->piggyEnabled($uid) || $this->isPiggyType((string) ($transaction['type'] ?? ''))
        );
        if ($this->isPiggyType((string) $data['type']) || $this->isPiggyType((string) ($transaction['type'] ?? ''))) {
            $this->guardPiggy($request, $ownerId, $data, (int) $transaction['id']);
        }
        $id = (int) $transaction['id'];
        Transaction::updateById($id, $data);
        $this->storeAttachments($request, $id, $uid);
        $remove = $request->input('remove_attachments');
        if (is_array($remove)) {
            foreach ($remove as $attachmentId) {
                $aid = (int) $attachmentId;
                if ($aid > 0) {
                    Transaction::deleteAttachmentOwned($aid, $uid);
                }
            }
        }
        Session::flash('success', 'Movimento aggiornato.');
        Response::redirect($this->afterMovement($request, (string) $data['type']));
    }

    public function destroy(Request $request): void
    {
        $uid = Auth::userId();
        $transaction = Transaction::findManageable((int) $request->param('id'), $uid, 'transactions', 'Movimento non trovato.');
        if ((string) ($transaction['type'] ?? '') === 'savings'
            && !Transaction::piggyCovered(Household::memberIds($uid), $uid, (int) $transaction['id'])) {
            Session::flash('error', 'Non puoi eliminare questo versamento: un prelievo resterebbe scoperto.');
            Response::redirect($this->afterMovement($request, 'savings'));
        }
        \App\Services\Trash::discardTransaction($transaction, $uid);
        Session::flash('success', 'Movimento spostato nel cestino.');
        Response::redirect($this->afterMovement($request, (string) ($transaction['type'] ?? '')));
    }

    /**
     * Elimina in blocco i movimenti selezionati. Ogni riga passa dai permessi del record;
     * un versamento che lascerebbe scoperto un prelievo viene saltato.
     */
    public function bulk(Request $request): void
    {
        $uid = Auth::userId();
        $azione = $request->string('azione');
        $rawIds = $request->input('ids', []);
        $ids = [];
        foreach (is_array($rawIds) ? $rawIds : [] as $raw) {
            $id = (int) $raw;
            if ($id > 0) {
                $ids[] = $id;
            }
        }
        $ids = array_values(array_unique($ids));
        if ($ids === [] || $azione !== 'elimina') {
            Session::flash('error', 'Seleziona almeno un movimento.');
            Response::redirect($this->backTo($request));
        }
        $rows = [];
        $noPermission = 0;
        foreach ($ids as $id) {
            $row = Transaction::find($id);
            if ($row === null) {
                $noPermission++;
                continue;
            }
            $owner = (int) ($row['user_id'] ?? 0);
            if (!HouseholdAccess::canEditRecord($uid, $owner, 'transactions', HouseholdAccess::rowIsShared($row))) {
                $noPermission++;
                continue;
            }
            $rows[] = $row;
        }
        usort(
            $rows,
            static fn (array $a, array $b): int => ((string) ($a['type'] ?? '') === 'savings' ? 1 : 0)
                <=> ((string) ($b['type'] ?? '') === 'savings' ? 1 : 0)
        );
        $done = 0;
        $blocked = 0;
        $memberIds = Household::memberIds($uid);
        foreach ($rows as $row) {
            if ((string) ($row['type'] ?? '') === 'savings'
                && !Transaction::piggyCovered($memberIds, $uid, (int) $row['id'])) {
                $blocked++;
                continue;
            }
            \App\Services\Trash::discardTransaction($row, $uid);
            $done++;
        }
        $msg = $done === 1 ? '1 movimento spostato nel cestino.' : $done . ' movimenti spostati nel cestino.';
        if ($done === 0) {
            $msg = 'Nessun movimento eliminato.';
        }
        $msg .= bulk_skipped_note(0, $noPermission);
        if ($blocked > 0) {
            $msg .= ' ' . ($blocked === 1
                ? '1 versamento saltato: un prelievo resterebbe scoperto.'
                : $blocked . ' versamenti saltati: un prelievo resterebbe scoperto.');
        }
        Session::flash($done > 0 ? 'success' : 'error', $msg);
        Response::redirect($this->backTo($request));
    }

    private function backTo(Request $request, string $fallback = '/app/movimenti'): string
    {
        $to = $request->string('to');

        return $to !== '' ? safe_app_path($to, $fallback) : $fallback;
    }

    private function movementFallback(string $type): string
    {
        return $this->isPiggyType($type) ? '/app/salvadanaio' : '/app/movimenti';
    }

    public function categories(Request $request): void
    {
        $uid = Auth::userId();
        $filters = [
            'type' => $request->string('type'),
            'q' => $request->string('q'),
        ];
        if (Household::isOwner($uid)) {
            $categories = [];
            foreach (Household::memberIds($uid) as $memberId) {
                foreach (Category::forUser($memberId, 'name ASC') as $category) {
                    $categories[] = $category;
                }
            }
            usort(
                $categories,
                static fn (array $a, array $b): int => strcmp(
                    mb_strtolower((string) ($a['name'] ?? '')),
                    mb_strtolower((string) ($b['name'] ?? ''))
                )
            );
        } else {
            $categories = Category::forUser($uid, 'name ASC');
        }
        if (in_array($filters['type'], ['income', 'expense'], true)) {
            $categories = array_values(array_filter(
                $categories,
                static fn (array $category): bool => $category['type'] === $filters['type']
            ));
        }
        $query = mb_strtolower(trim($filters['q']));
        if ($query !== '') {
            $categories = array_values(array_filter(
                $categories,
                static fn (array $category): bool => str_contains(mb_strtolower((string) $category['name']), $query)
            ));
        }
        View::render('app.categories', [
            'title' => 'Categorie',
            'categories' => $categories,
            'filters' => $filters,
            'currentUserId' => $uid,
            'isPrincipal' => Household::isOwner($uid),
        ], 'app');
    }

    public function createCategory(Request $request): void
    {
        View::render('app.category-form', [
            'title' => 'Nuova categoria',
            'category' => null,
        ], 'app');
    }

    public function editCategory(Request $request): void
    {
        $category = Category::findManageable((int) $request->param('id'), Auth::userId(), null, 'Categoria non trovata.');
        View::render('app.category-form', [
            'title' => 'Modifica categoria',
            'category' => $category,
        ], 'app');
    }

    public function storeCategory(Request $request): void
    {
        $uid = Auth::userId();
        $errors = Validator::validate($request->all(), [
            'name' => 'required|max:60',
            'type' => 'required|in:income,expense',
        ]);
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        $name = $request->string('name');
        $similar = Category::similarInFamily($uid, $name);
        if ($similar !== [] && $request->string('similar_for') !== Category::fold($name)) {
            View::render('app.category-form', [
                'title' => 'Nuova categoria',
                'category' => null,
                'old' => [
                    'name' => $name,
                    'type' => $request->string('type'),
                    'color' => self::categoryColor($request->string('color')),
                ],
                'similar' => $similar,
                'similarFor' => Category::fold($name),
            ], 'app');
        }
        Category::create([
            'user_id' => $uid,
            'name' => $name,
            'type' => $request->string('type'),
            'color' => self::categoryColor($request->string('color')),
        ]);
        Session::flash('success', 'Categoria creata.');
        Response::redirect('/app/categorie');
    }

    public function updateCategory(Request $request): void
    {
        $uid = Auth::userId();
        $category = Category::findManageable((int) $request->param('id'), $uid, null, 'Categoria non trovata.');
        $errors = Validator::validate($request->all(), [
            'name' => 'required|max:60',
            'type' => 'required|in:income,expense',
        ]);
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        Category::updateById((int) $category['id'], [
            'name' => $request->string('name'),
            'type' => $request->string('type'),
            'color' => self::categoryColor($request->string('color')),
        ]);
        Session::flash('success', 'Categoria aggiornata.');
        Response::redirect('/app/categorie');
    }

    public function destroyCategory(Request $request): void
    {
        $uid = Auth::userId();
        $id = (int) $request->param('id');
        $category = Category::findManageable($id, $uid, null, 'Categoria non trovata.');
        $ownerId = (int) ($category['user_id'] ?? $uid);
        Database::execute('UPDATE transactions SET category_id = NULL WHERE user_id = ? AND category_id = ?', [$ownerId, $id]);
        Category::deleteManageable($id, $uid, null);
        Session::flash('success', 'Categoria eliminata.');
        Response::redirect('/app/categorie');
    }

    /**
     * @param list<int> $ids
     * @param list<string> $categoryNames
     * @return array{type:string,from:string,to:string,user_id:int,q:string,sort:string,dir:string,when:string,today:string,category:string}
     */
    private function listFilters(Request $request, int $uid, array $ids, array $categoryNames): array
    {
        $when = $request->string('when');
        if (!in_array($when, ['avvenuti', 'previsti'], true)) {
            $when = '';
        }
        $memberRaw = $request->string('user_id');
        if ($memberRaw === '') {
            $member = $uid;
        } elseif ($memberRaw === '0') {
            $member = 0;
        } else {
            $member = (int) $memberRaw;
            if (!in_array($member, $ids, true)) {
                $member = $uid;
            }
        }

        return [
            'type' => $request->string('type'),
            'from' => $request->string('from'),
            'to' => $request->string('to'),
            'user_id' => $member,
            'q' => $request->string('q'),
            'sort' => $request->string('sort', 'occurred_on'),
            'dir' => $request->string('dir', 'desc'),
            'when' => $when,
            'today' => date('Y-m-d'),
            'category' => Category::pickName($categoryNames, $request->string('categoria')),
        ];
    }

    /** @return array{peers:list<array<string,mixed>>,peerAccounts:list<array<string,mixed>>} */
    private function transferChoices(int $uid): array
    {
        $peers = [];
        $peerAccounts = [];
        foreach (Household::members($uid) as $person) {
            if ((int) $person['id'] === $uid) {
                continue;
            }
            $peers[] = $person;
            foreach (Account::forUser((int) $person['id']) as $account) {
                if ((int) $account['is_archived'] === 1) {
                    continue;
                }
                $peerAccounts[] = [
                    'id' => (int) $account['id'],
                    'user_id' => (int) $person['id'],
                    'name' => (string) $account['name'],
                ];
            }
        }

        return ['peers' => $peers, 'peerAccounts' => $peerAccounts];
    }

    private function piggyEnabled(int $uid): bool
    {
        $user = User::find($uid);

        return (int) ($user['piggy_enabled'] ?? 0) === 1;
    }

    private function isPiggyType(string $type): bool
    {
        return in_array($type, ['savings', 'withdrawal'], true);
    }

    private function afterMovement(Request $request, string $type): string
    {
        return $this->backTo($request, $this->movementFallback($type));
    }

    /** @param array<string, mixed> $data */
    private function guardPiggy(Request $request, int $uid, array $data, int $excludeId = 0): void
    {
        $incoming = null;
        if ($this->isPiggyType((string) $data['type'])) {
            $incoming = [
                'type' => (string) $data['type'],
                'amount' => (float) $data['amount'],
                'occurred_on' => (string) $data['occurred_on'],
            ];
        }
        if (!Transaction::piggyCovered(Household::memberIds($uid), $uid, $excludeId, $incoming)) {
            Validator::fail($request, ['amount' => 'Nel salvadanaio non resta abbastanza per coprire i prelievi.']);
        }
    }

    /** @return array<string, mixed> */
    private function payload(Request $request, int $uid, bool $allowSavings): array
    {
        $typeGuess = $request->string('type');
        $toCash = $allowSavings && $typeGuess === 'withdrawal' && $request->string('to_cash') === '1';
        $rules = [
            'type' => 'required|in:income,expense,transfer' . ($allowSavings ? ',savings,withdrawal' : ''),
            'amount' => 'required|numeric',
            'occurred_on' => 'required',
        ];
        if (!$toCash) {
            $rules['account_id'] = 'required|numeric';
        }
        $errors = Validator::validate($request->all(), $rules);
        if ($errors !== []) {
            Validator::fail($request, $errors);
        }
        $type = $request->string('type');
        $categoryId = $request->int('category_id');
        $toUser = 0;
        $toAccount = 0;
        $accountId = $toCash ? 0 : $request->int('account_id');
        if ($type === 'transfer') {
            $categoryId = 0;
            $toUser = $request->int('transfer_to_user_id');
            $toAccount = $request->int('transfer_to_account_id');
            $ids = Household::memberIds($uid);
            if ($toUser === $uid || !in_array($toUser, $ids, true)) {
                Validator::fail($request, ['transfer_to_user_id' => 'Scegli un altro componente dell\'azienda.']);
            }
            Account::findOwned($accountId, $uid);
            $destination = Account::owned($toAccount, $toUser);
            if ($destination === null || (int) ($destination['is_archived'] ?? 0) === 1) {
                Validator::fail($request, ['transfer_to_account_id' => 'Scegli il conto di chi riceve i soldi.']);
            }
        } elseif ($type === 'withdrawal') {
            $categoryId = 0;
            if (!$toCash) {
                $destination = Account::owned($accountId, $uid);
                if ($destination === null || (int) ($destination['is_archived'] ?? 0) === 1) {
                    Validator::fail($request, ['account_id' => 'Scegli il conto su cui versare il prelievo.']);
                }
            }
        } else {
            Account::findOwned($accountId, $uid);
            if ($categoryId > 0) {
                Category::findOwned($categoryId, $uid);
            }
        }
        $amount = abs((float) $request->input('amount'));
        if ($this->isPiggyType($type) && $amount <= 0) {
            Validator::fail($request, ['amount' => 'Indica un importo maggiore di zero.']);
        }
        $paymentMethod = $request->string('payment_method');
        if (!array_key_exists($paymentMethod, payment_methods())) {
            $paymentMethod = '';
        }

        return [
            'account_id' => $accountId,
            'category_id' => $categoryId > 0 ? $categoryId : null,
            'member_id' => null,
            'type' => $type,
            'transfer_to_user_id' => $toUser > 0 ? $toUser : null,
            'transfer_to_account_id' => $toAccount > 0 ? $toAccount : null,
            'to_cash' => $type === 'withdrawal' && $toCash ? 1 : 0,
            'amount' => $amount,
            'description' => $request->string('description'),
            'payment_method' => $paymentMethod,
            'occurred_on' => $request->string('occurred_on'),
            'hide_from_family' => $request->bool('hide_from_family') ? 1 : 0,
            'job_id' => \App\Models\Job::idForHousehold($request->int('job_id'), $uid),
        ];
    }

    private static function categoryColor(string $value): string
    {
        return preg_match('/^#[0-9A-Fa-f]{6}$/', $value) ? $value : '#D4784A';
    }

    private function storeAttachments(Request $request, int $transactionId, int $userId): void
    {
        $shared = !$request->bool('hide_from_family');
        foreach ($this->uploadedFiles($request, 'attachments') as $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            try {
                StorageQuota::assertCanStore($userId, (int) ($file['size'] ?? 0));
                $stored = Uploader::document($file, 'transactions', 10485760);
                Transaction::addAttachment($transactionId, $userId, $stored);
                $this->mirrorAttachmentToFiles($userId, $stored, $shared, $transactionId);
            } catch (\RuntimeException $e) {
                Session::flash('warn', $e->getMessage());
            }
        }
    }

    /** @param array{path:string,mime:string,size:int,original:string} $stored */
    private function mirrorAttachmentToFiles(int $userId, array $stored, bool $shared, int $transactionId): void
    {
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
        $title = mb_substr((string) ($stored['original'] ?? 'Allegato movimento'), 0, 200);
        CompanyAsset::create([
            'user_id' => $userId,
            'household_id' => $hid,
            'kind' => CompanyAsset::KIND_FILE,
            'title' => $title !== '' ? $title : 'Allegato movimento #' . $transactionId,
            'original_name' => mb_substr((string) ($stored['original'] ?? ''), 0, 240),
            'path' => '/uploads/files/' . $name,
            'mime' => mb_substr((string) ($stored['mime'] ?? ''), 0, 120),
            'size_bytes' => (int) ($stored['size'] ?? 0),
            'share_mode' => $shared && HouseholdAccess::can($userId, 'files', HouseholdAccess::ACTION_EDIT) ? 'company' : 'private',
            'supplier' => '',
            'category' => 'Prima nota',
            'cost_center' => '',
            'description' => 'Caricato dal movimento #' . $transactionId,
            'invoice_number' => '',
            'document_date' => date('Y-m-d'),
            'currency' => 'EUR',
        ]);
    }

    /** @return list<array<string, mixed>> */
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

    /**
     * @param list<array<string, mixed>> $items
     * @return list<array{label:string,a:float,b:float}>
     */
    private function transactionChartSeries(array $items): array
    {
        $monthsIt = [1 => 'gen', 2 => 'feb', 3 => 'mar', 4 => 'apr', 5 => 'mag', 6 => 'giu', 7 => 'lug', 8 => 'ago', 9 => 'set', 10 => 'ott', 11 => 'nov', 12 => 'dic'];
        $bucket = [];
        foreach ($items as $row) {
            $date = (string) ($row['occurred_on'] ?? '');
            if (!preg_match('/^(\d{4})-(\d{2})/', $date, $m)) {
                continue;
            }
            $type = (string) ($row['type'] ?? '');
            $amount = abs((float) ($row['amount'] ?? 0));
            if ($amount <= 0) {
                continue;
            }
            $key = $m[1] . '-' . $m[2];
            if (!isset($bucket[$key])) {
                $monthNum = (int) $m[2];
                $bucket[$key] = [
                    'label' => ($monthsIt[$monthNum] ?? $m[2]) . ' ' . substr($m[1], 2),
                    'a' => 0.0,
                    'b' => 0.0,
                ];
            }
            if ($type === 'income' || $type === 'withdrawal') {
                $bucket[$key]['a'] += $amount;
            } elseif ($type === 'expense' || $type === 'savings') {
                $bucket[$key]['b'] += $amount;
            }
        }
        ksort($bucket);
        $out = [];
        foreach ($bucket as $row) {
            $out[] = [
                'label' => (string) $row['label'],
                'a' => round((float) $row['a'], 2),
                'b' => round((float) $row['b'], 2),
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return list<array{label:string,total:float,count:int}>
     */
    private function transactionTypeBreakdown(array $items): array
    {
        $order = ['income', 'expense', 'transfer', 'savings', 'withdrawal'];
        $bucket = [];
        foreach ($items as $row) {
            $type = (string) ($row['type'] ?? '');
            if ($type === '') {
                continue;
            }
            $amount = abs((float) ($row['amount'] ?? 0));
            if ($amount <= 0) {
                continue;
            }
            if (!isset($bucket[$type])) {
                $bucket[$type] = [
                    'label' => movement_label($type),
                    'total' => 0.0,
                    'count' => 0,
                ];
            }
            $bucket[$type]['total'] += $amount;
            $bucket[$type]['count']++;
        }
        $out = [];
        foreach ($order as $key) {
            if (!isset($bucket[$key])) {
                continue;
            }
            $out[] = [
                'label' => (string) $bucket[$key]['label'],
                'total' => round((float) $bucket[$key]['total'], 2),
                'count' => (int) $bucket[$key]['count'],
            ];
        }
        foreach ($bucket as $key => $row) {
            if (in_array($key, $order, true)) {
                continue;
            }
            $out[] = [
                'label' => (string) $row['label'],
                'total' => round((float) $row['total'], 2),
                'count' => (int) $row['count'],
            ];
        }

        return $out;
    }
}
