<?php

declare(strict_types=1);

namespace App\Core;

use App\Models\Admin;
use App\Models\Category;
use App\Models\Household;
use App\Models\Page;
use App\Models\PageTemplate;

final class Seeder
{
    public static function run(): void
    {
        if (Admin::count() === 0) {
            Admin::create([
                'name' => 'Amministratore',
                'email' => 'admin@familyplan.local',
                'password' => Auth::hash('ChangeMe!FamilyPlan2026'),
                'must_change_password' => 1,
            ]);
        }

        foreach (Settings::defaults() as $key => $value) {
            $exists = Database::fetch('SELECT id FROM settings WHERE setting_key = ?', [$key]);
            if (!$exists) {
                Database::insert('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)', [$key, $value]);
            }
        }
        Settings::hydrate();
        if (Settings::get('auth_login_title') === 'Bentornato nella tua casa digitale.') {
            Settings::put('auth_login_title', Settings::defaults()['auth_login_title']);
        }
        if (Settings::get('theme_version', '') !== '3') {
            if (in_array(Settings::get('font_heading', ''), ['', 'Literata'], true)) {
                Settings::put('font_heading', 'Plus Jakarta Sans');
            }
            if (in_array(Settings::get('font_body', ''), ['', 'Outfit'], true)) {
                Settings::put('font_body', 'Plus Jakarta Sans');
            }
            Settings::put('theme_version', '3');
        }
        if (Settings::get('theme_version', '') !== '4') {
            if (in_array(Settings::get('font_heading', ''), ['', 'Plus Jakarta Sans', 'Literata'], true)) {
                Settings::put('font_heading', 'Inter');
            }
            if (in_array(Settings::get('font_body', ''), ['', 'Plus Jakarta Sans', 'Outfit'], true)) {
                Settings::put('font_body', 'Inter');
            }
            Settings::put('theme_version', '4');
        }
        Household::backfill();

        if (PageTemplate::count() === 0) {
            PageTemplate::create([
                'name' => 'Landing editoriale',
                'slug' => 'landing',
                'is_default' => 1,
                'css' => '',
                'html' => <<<'HTML'
<section class="hero">
  <div class="wrap hero-grid">
    <div>
      <p class="eyebrow">{{site_name}}</p>
      <h1>{{title}}</h1>
      <p class="lede">{{excerpt}}</p>
      <div class="hero-actions">
        <a class="btn btn-primary" href="/register">Inizia gratis</a>
        <a class="btn btn-ghost" href="/login">Ho già un account</a>
      </div>
    </div>
    <div class="hero-card">{{content}}</div>
  </div>
</section>
HTML,
            ]);
            PageTemplate::create([
                'name' => 'Pagina semplice',
                'slug' => 'simple',
                'is_default' => 0,
                'css' => '',
                'html' => <<<'HTML'
<section class="page-simple">
  <div class="wrap prose">
    <p class="eyebrow">{{site_name}}</p>
    <h1>{{title}}</h1>
    <div class="page-body">{{content}}</div>
  </div>
</section>
HTML,
            ]);
        }

        if (Page::count() === 0) {
            $landingId = (int) Database::fetch('SELECT id FROM page_templates WHERE slug = ?', ['landing'])['id'];
            $simpleId = (int) Database::fetch('SELECT id FROM page_templates WHERE slug = ?', ['simple'])['id'];
            Page::create([
                'title' => 'Il gestionale per la tua azienda',
                'slug' => 'home',
                'template_id' => $landingId,
                'excerpt' => 'Eventi, spese, budget e conti. Ogni membro dell\'azienda ha il proprio spazio, protetto e sempre sotto controllo.',
                'content' => '<ul class="feature-list"><li><strong>Calendario condiviso</strong> per ricorrenze, scadenze e impegni.</li><li><strong>Spese e budget</strong> con categorie, conti e andamento mensile.</li><li><strong>Sicurezza vera</strong>: 2FA, isolamento dei dati, protezioni anti-abuso.</li></ul>',
                'meta_title' => 'BizPlan — gestisci l\'azienda',
                'meta_description' => 'Pianifica appuntamenti, rapportini e conti della tua azienda.',
                'meta_keywords' => 'azienda, budget, clienti, rapportini',
                'is_published' => 1,
                'is_home' => 1,
                'menu_order' => 10,
            ]);
            Page::create([
                'title' => 'Privacy',
                'slug' => 'privacy',
                'template_id' => $simpleId,
                'excerpt' => '',
                'content' => '<p>FamilyPlan tratta solo i dati necessari a erogare il servizio. Ogni utente vede esclusivamente le proprie informazioni. Le password sono conservate in forma hashata e l\'autenticazione a due fattori è disponibile per tutti gli account.</p>',
                'meta_title' => 'Privacy — FamilyPlan',
                'meta_description' => 'Informativa sulla privacy di FamilyPlan.',
                'meta_keywords' => 'privacy',
                'is_published' => 1,
                'is_home' => 0,
                'menu_order' => 20,
            ]);
            Page::create([
                'title' => 'Termini di servizio',
                'slug' => 'termini',
                'template_id' => $simpleId,
                'excerpt' => '',
                'content' => '<p>La registrazione a FamilyPlan è gratuita. L\'utente è responsabile delle informazioni inserite e dell\'uso corretto dell\'account. È vietato tentare di accedere ai dati di altri utenti o di saturare il servizio con richieste automatiche.</p>',
                'meta_title' => 'Termini — FamilyPlan',
                'meta_description' => 'Termini di servizio FamilyPlan.',
                'meta_keywords' => 'termini',
                'is_published' => 1,
                'is_home' => 0,
                'menu_order' => 30,
            ]);
        }
    }
}
