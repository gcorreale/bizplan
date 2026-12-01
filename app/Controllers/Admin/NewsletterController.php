<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\User;
use App\Services\NewsletterDispatch;

final class NewsletterController
{
    public function index(Request $request): void
    {
        $campaignId = $request->int('invio');
        $campaign = $campaignId > 0 ? NewsletterDispatch::status($campaignId) : null;
        if ($campaign !== null && $campaign['total'] === 0 && $campaign['subject'] === '') {
            $campaign = null;
        }
        $tab = strtolower($request->string('tab', 'invio'));
        if (!in_array($tab, ['invio', 'iscritti', 'storico'], true)) {
            $tab = 'invio';
        }
        if ($campaignId > 0) {
            $tab = 'invio';
        }
        $subscribers = User::newsletterRecipients();
        View::render('admin.newsletter', [
            'title' => 'Newsletter',
            'tab' => $tab,
            'recipients' => count($subscribers),
            'subscribers' => $subscribers,
            'campaign' => $campaign,
            'history' => NewsletterDispatch::archive(),
            'totals' => NewsletterDispatch::totals(),
        ], 'admin');
    }

    public function show(Request $request): void
    {
        $id = (int) $request->param('id');
        $newsletter = NewsletterDispatch::find($id);
        if ($newsletter === null) {
            Session::flash('error', 'Newsletter non trovata.');
            Response::redirect('/admin/newsletter');
        }
        View::render('admin.newsletter-show', [
            'title' => 'Newsletter',
            'newsletter' => $newsletter,
            'status' => NewsletterDispatch::status($id),
            'people' => NewsletterDispatch::recipientRows($id),
        ], 'admin');
    }

    public function send(Request $request): void
    {
        $subject = $request->string('subject');
        $html = trim((string) $request->input('content', ''));
        $plain = trim(html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'));
        if ($subject === '' || mb_strlen($subject) > 160) {
            Session::flash('error', 'Scrivi un oggetto, massimo 160 caratteri.');
            Session::flash('old', ['subject' => $subject, 'content' => $html]);
            Response::redirect('/admin/newsletter?tab=invio');
        }
        if ($plain === '') {
            Session::flash('error', 'Scrivi il messaggio della newsletter.');
            Session::flash('old', ['subject' => $subject, 'content' => $html]);
            Response::redirect('/admin/newsletter?tab=invio');
        }
        if (User::newsletterRecipients() === []) {
            Session::flash('error', 'Nessun utente attivo ha scelto di ricevere la newsletter.');
            Response::redirect('/admin/newsletter?tab=invio');
        }

        $id = NewsletterDispatch::enqueue($subject, $html);
        $status = NewsletterDispatch::sendBatch($id);
        if ($status['pending'] > 0) {
            Session::flash('success', 'Invio avviato. La pagina continua da sola, a piccoli gruppi.');
        } elseif ($status['sent'] === 0) {
            Session::flash('error', 'Nessuna email è partita. Controlla la configurazione SMTP e riprova gli invii falliti.');
        } elseif ($status['failed'] > 0) {
            Session::flash('success', 'Newsletter inviata a ' . $status['sent'] . ' utenti. ' . $status['failed'] . ' invii non riusciti.');
        } else {
            Session::flash('success', 'Newsletter inviata a ' . $status['sent'] . ' utenti.');
        }
        Response::redirect('/admin/newsletter?tab=invio&invio=' . $id);
    }

    public function continueSend(Request $request): void
    {
        $id = (int) $request->param('id');
        $status = NewsletterDispatch::sendBatch($id);
        if ($status['subject'] === '' && $status['total'] === 0) {
            Session::flash('error', 'Invio non trovato.');
            Response::redirect('/admin/newsletter?tab=invio');
        }
        if ($status['pending'] === 0) {
            if ($status['sent'] === 0) {
                Session::flash('error', 'Nessuna email è partita. Controlla la configurazione SMTP e riprova gli invii falliti.');
            } elseif ($status['failed'] > 0) {
                Session::flash('success', 'Newsletter inviata a ' . $status['sent'] . ' utenti. ' . $status['failed'] . ' invii non riusciti.');
            } else {
                Session::flash('success', 'Newsletter inviata a ' . $status['sent'] . ' utenti.');
            }
        }
        Response::redirect('/admin/newsletter?tab=invio&invio=' . $id);
    }

    public function retry(Request $request): void
    {
        $id = (int) $request->param('id');
        NewsletterDispatch::retryFailed($id);
        NewsletterDispatch::sendBatch($id);
        Session::flash('success', 'Nuovo tentativo per gli invii non riusciti.');
        Response::redirect('/admin/newsletter?tab=invio&invio=' . $id);
    }
}
