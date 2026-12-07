<?php namespace Aero\Crm\Controllers;

use Aero\Crm\Classes\TenantUsers;
use Aero\Crm\Models\Ticket;
use Aero\Crm\Models\TicketReply;
use Backend\Classes\Controller;
use BackendAuth;
use BackendMenu;

class Tickets extends Controller
{
    public $implement = [
        \Backend\Behaviors\FormController::class,
        \Backend\Behaviors\ListController::class,
    ];

    public $formConfig = 'config_form.yaml';
    public $listConfig = 'config_list.yaml';

    public $requiredPermissions = ['aero.crm.manage_tickets'];

    public function __construct()
    {
        parent::__construct();
        BackendMenu::setContext('Aero.Crm', 'crm', 'crm-tickets');
    }

    public function listExtendQuery($query): void
    {
        $query->visibleTo(BackendAuth::getUser(), TenantUsers::currentTenantId())
            ->with(['department', 'assignee'])
            ->withCount('replies');
    }

    /** Sin esto se podría abrir por URL un ticket de otro departamento/tenant. */
    public function formExtendQuery($query): void
    {
        $query->visibleTo(BackendAuth::getUser(), TenantUsers::currentTenantId());
    }

    public function formExtendModel($model): void
    {
        if (!$model->exists) {
            $model->tenant_id = TenantUsers::currentTenantId();
        }
    }

    /** Tenant y admin vinculado: solo para el superadmin / mesa de la plataforma. */
    public function formExtendFields($form): void
    {
        $user = BackendAuth::getUser();
        $platform = $form->model->exists ? !$form->model->tenant_id : ($user?->is_superuser || !TenantUsers::currentTenantId());

        if (!$platform) {
            $form->removeField('origin_tenant_id');
            $form->removeField('requester_user_id');
        }
    }

    public function formAfterSave($model): void
    {
        $data = post('Ticket', []);

        $this->addAgentReply($model, (string) ($data['new_reply'] ?? ''), !empty($data['reply_internal']));
    }

    /**
     * Crea la respuesta de un agente. Ignora una idéntica del mismo agente en los
     * últimos 2 minutos (doble clic / doble envío) y devuelve null en ese caso.
     */
    protected function addAgentReply(Ticket $ticket, string $body, bool $internal): ?TicketReply
    {
        $body = trim($body);
        $userId = BackendAuth::getUser()?->id;

        if ($body === '') {
            return null;
        }

        $dup = TicketReply::where('ticket_id', $ticket->id)
            ->where('user_id', $userId)
            ->where('is_internal', $internal)
            ->where('body', $body)
            ->where('created_at', '>=', now()->subMinutes(2))
            ->exists();

        if ($dup) {
            return null;
        }

        $reply = TicketReply::create([
            'ticket_id'   => $ticket->id,
            'user_id'     => $userId,
            'body'        => $body,
            'is_internal' => $internal,
        ]);

        if (!$internal && !$ticket->first_response_at) {
            $ticket->first_response_at = now();
            $ticket->forceSave();
        }

        if (!$internal) {
            \Event::fire('aero.crm.ticket.agentReplied', [$ticket, $reply]);
        }

        return $reply;
    }

    protected function visibleTicket($id): Ticket
    {
        return Ticket::visibleTo(BackendAuth::getUser(), TenantUsers::currentTenantId())->findOrFail((int) $id);
    }

    /** Solo respuestas de agente, y solo su autor (o el superadmin). */
    protected function editableReply(Ticket $ticket, $replyId): TicketReply
    {
        $reply = TicketReply::where('ticket_id', $ticket->id)->findOrFail((int) $replyId);
        $user = BackendAuth::getUser();

        if ($reply->author_type !== TicketReply::AGENT || !($user->is_superuser || $reply->user_id === $user->id)) {
            throw new \ApplicationException('Solo puedes modificar tus propias respuestas.');
        }

        return $reply;
    }

    /** Botón «Enviar respuesta»: envía una sola vez y recarga la ficha. */
    public function onSendReply()
    {
        $ticket = $this->visibleTicket(post('ticket_id'));
        $data = post('Ticket', []);

        if (trim((string) ($data['new_reply'] ?? '')) === '') {
            throw new \ApplicationException('Escribe la respuesta antes de enviarla.');
        }

        $this->addAgentReply($ticket, (string) $data['new_reply'], !empty($data['reply_internal']));
        \Flash::success('Respuesta enviada.');

        return \Backend::redirect('aero/crm/tickets/update/' . $ticket->id);
    }

    public function onEditReplyForm()
    {
        $ticket = $this->visibleTicket(post('ticket_id'));

        return $this->makePartial('$/aero/crm/controllers/tickets/_edit_reply.php', [
            'reply'    => $this->editableReply($ticket, post('reply_id')),
            'ticketId' => $ticket->id,
        ]);
    }

    public function onEditReply()
    {
        $ticket = $this->visibleTicket(post('ticket_id'));
        $reply = $this->editableReply($ticket, post('reply_id'));
        $body = trim((string) post('body'));

        if ($body === '') {
            throw new \ApplicationException('La respuesta no puede quedar vacía.');
        }

        $reply->body = $body;
        $reply->save();
        \Flash::success('Respuesta actualizada.');

        return \Backend::redirect('aero/crm/tickets/update/' . $ticket->id);
    }

    public function onDeleteReply()
    {
        $ticket = $this->visibleTicket(post('ticket_id'));
        $this->editableReply($ticket, post('reply_id'))->delete();
        \Flash::success('Respuesta eliminada.');

        return \Backend::redirect('aero/crm/tickets/update/' . $ticket->id);
    }
}
