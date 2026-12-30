<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\TestCase;

final class ListFilterEnterTest extends TestCase
{
    public function testAppJsSubmitsListFiltersOnEnterWithoutTouchingOtherForms(): void
    {
        $js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js');

        $this->assertStringContainsString('initListFilterEnter', $js);
        $this->assertStringContainsString('form.filters, form.contact-toolbar, form.inline[action="/app/budget"], form.admin-users-filters, form.visit-filters', $js);
        $this->assertStringContainsString("event.key !== 'Enter'", $js);
        $this->assertStringContainsString('HTMLSelectElement', $js);
        $this->assertStringContainsString('data-cat-add', $js);
        $this->assertStringContainsString('requestSubmit', $js);
        $this->assertStringNotContainsString('biz-everything-form', $this->enterBlock($js));
        $this->assertStringNotContainsString('data-ledger-select', $this->enterBlock($js));
        $this->assertStringNotContainsString('deadline-pager-goto', $this->enterBlock($js));
    }

    public function testFilterFormsKeepSubmitButtons(): void
    {
        $root = dirname(__DIR__) . '/views';
        $forms = [
            $root . '/app/deadlines.php' => ['id="deadline-filters"', 'type="submit"'],
            $root . '/app/ledgers.php' => ['id="schede-filters"', 'Applica filtri'],
            $root . '/app/transactions.php' => ['id="movimenti-filters"', 'Applica filtri'],
            $root . '/app/contacts.php' => ['class="contact-toolbar"', 'type="submit"'],
            $root . '/app/events.php' => ['id="cal-filters"', 'type="submit"'],
            $root . '/app/commercial-docs.php' => ['id="commercial-filters"', 'type="submit"'],
            $root . '/app/assets.php' => ['class="filters"', 'type="submit"'],
            $root . '/app/work-reports.php' => ['class="filters report-toolbar"', 'type="submit"'],
            $root . '/app/warehouse.php' => ['id="wh-filters-giacenze"', 'type="submit"'],
            $root . '/app/categories.php' => ['class="filters"', 'Applica filtri'],
            $root . '/app/board.php' => ['class="form filters"', 'type="submit"'],
            $root . '/app/members.php' => ['id="azienda-filters"', 'type="submit"'],
            $root . '/app/budgets.php' => ['class="inline"', 'type="submit"'],
            $root . '/app/dashboard.php' => ['class="filters"', 'Applica filtri'],
            $root . '/admin/users.php' => ['class="form admin-users-filters"', 'type="submit"'],
            $root . '/admin/visits.php' => ['class="visit-filters"', 'type="submit"', '<th>IP</th>'],
            $root . '/admin/stats.php' => ['class="filters"', 'Applica filtri'],
        ];

        foreach ($forms as $path => $needles) {
            $html = (string) file_get_contents($path);
            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $html, $path . ' missing ' . $needle);
            }
            $this->assertStringNotContainsString('onkeydown=', $html, $path);
            $this->assertDoesNotMatchRegularExpression('/<form[^>]*filters[^>]*>[\s\S]*?<button[^>]*type="button"[^>]*>[^<]*(Cerca|Filtra|Applica)/', $html, $path);
        }
    }

    public function testLayoutsBumpAppJsCacheAfterEnterSubmit(): void
    {
        $app = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/app.php');
        $admin = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/admin.php');
        $auth = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/auth.php');
        $public = (string) file_get_contents(dirname(__DIR__) . '/views/layouts/public.php');

        $this->assertStringContainsString('/assets/js/app.js?v=101', $app);
        $this->assertStringContainsString('/assets/js/app.js?v=101', $admin);
        $this->assertStringContainsString('/assets/js/app.js?v=101', $auth);
        $this->assertStringContainsString('/assets/js/app.js?v=101', $public);
    }

    private function enterBlock(string $js): string
    {
        $start = strpos($js, 'initListFilterEnter');
        $this->assertNotFalse($start);
        $end = strpos($js, 'document.querySelectorAll(\'[data-chart-visibility]\')', $start);
        $this->assertNotFalse($end);

        return substr($js, $start, $end - $start);
    }
}
