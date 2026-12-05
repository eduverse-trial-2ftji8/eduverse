<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\Mail\NotificationMailer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class SupportController extends Controller
{
    public function __construct(protected NotificationMailer $mailer) {}

    public function index(Request $request)
    {
        $query = SupportTicket::query()->with('user:id,name,email')->withCount('messages')->orderByDesc('id');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json($query->paginate(25));
    }

    public function show(SupportTicket $ticket)
    {
        $ticket->load(['messages' => fn ($query) => $query->orderBy('id'), 'user:id,name,email']);

        return response()->json(['ticket' => $ticket]);
    }

    public function reply(Request $request, SupportTicket $ticket)
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'is_internal' => ['nullable', 'boolean'],
        ]);

        $message = SupportMessage::create([
            'ticket_id' => $ticket->id,
            'user_id' => $request->user()->id,
            'body' => $data['body'],
            'is_internal' => (bool) ($data['is_internal'] ?? false),
        ]);

        if (! $message->is_internal) {
            $ticket->update(['status' => 'pending_user']);
            $recipient = User::find($ticket->user_id);

            if ($recipient) {
                try {
                    $this->mailer->supportReply($ticket, $message, $recipient);
                } catch (\Throwable $exception) {
                    Log::warning('Support reply email failed', ['ticket' => $ticket->id, 'error' => $exception->getMessage()]);
                }
            }
        }

        return response()->json(['message' => $message], 201);
    }

    public function close(SupportTicket $ticket)
    {
        $ticket->update(['status' => 'closed', 'closed_at' => now()]);

        return response()->json(['ticket' => $ticket->fresh()]);
    }
}
