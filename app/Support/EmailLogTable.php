<?php

namespace App\Support;

use App\Models\EmailLog;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The Email Logs table of both admin portals (HCD's per role, Accreditation's
 * for the division), paged on the server like the Audit Logs: DataTables'
 * server-side protocol, with the search box, a Sent / Failed filter and the
 * date range. Escaped HTML per cell; styled in public/css/email-logs.css.
 */
final class EmailLogTable
{
    /** Largest page the table may ask for. */
    private const MAX_PAGE = 100;

    /** Sortable table columns, by DataTables column index. */
    private const SORTABLE = [
        0 => 'created_at',
        1 => 'recipient_email',
        2 => 'subject',
        3 => 'record_label',
        4 => 'actor_name',
        5 => 'status',
    ];

    /**
     * One page of rows.
     *
     * @param  Closure(): Builder  $scope  The viewer's e-mails, as a fresh query each call.
     */
    /** Only what the table shows. */
    private const COLUMNS = [
        'id', 'created_at', 'status', 'subject', 'record_label', 'error', 'message_id', 'attempt',
        'recipient_email', 'recipient_name', 'recipient_division', 'recipient_role',
        'actor_name', 'actor_division', 'actor_role',
    ];

    public static function json(Closure $scope, Request $request): JsonResponse
    {
        $filtered  = $scope();
        $isFiltered = self::filter($filtered, $request);

        $length = (int) $request->input('length', 25);
        $length = $length < 1 ? 25 : min($length, self::MAX_PAGE);
        $start  = max(0, (int) $request->input('start', 0));

        $column    = self::SORTABLE[(int) $request->input('order.0.column', 0)] ?? 'created_at';
        $direction = strtolower((string) $request->input('order.0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $rows = (clone $filtered)
            ->select(self::COLUMNS)
            ->orderBy($column, $direction)
            // Recipients of one e-mail share a second: keep them in order.
            ->orderBy('id', $direction)
            ->skip($start)
            ->take($length)
            ->get();

        // Unfiltered — the usual first view — the two counts are the same
        // query: run it once.
        $total    = $scope()->count();
        $matching = $isFiltered ? $filtered->count() : $total;

        return response()->json([
            'draw'            => (int) $request->input('draw', 0),
            'recordsTotal'    => $total,
            'recordsFiltered' => $matching,
            'data'            => $rows->map(fn (EmailLog $log) => self::row($log))->all(),
        ]);
    }

    /** Applies the search box, the status filter and the date range; whether any was set. */
    private static function filter(Builder $query, Request $request): bool
    {
        $filtered = false;
        $search   = trim((string) $request->input('search.value', ''));

        if ($search !== '') {
            // LOWER() on both sides: PostgreSQL's LIKE is case-sensitive.
            $term     = '%' . mb_strtolower(addcslashes($search, '%_\\')) . '%';
            $filtered = true;

            $query->where(function ($q) use ($term) {
                foreach (['recipient_email', 'recipient_name', 'subject', 'record_label', 'actor_name', 'message_id'] as $column) {
                    $q->orWhereRaw("LOWER({$column}) LIKE ?", [$term]);
                }
            });
        }

        $status = $request->input('status_filter');

        if (in_array($status, [EmailLog::SENT, EmailLog::FAILED], true)) {
            $query->where('status', $status);
            $filtered = true;
        }

        // Whole days in the app's timezone.
        if ($from = self::date($request->input('date_from'))) {
            $query->where('created_at', '>=', $from->startOfDay());
            $filtered = true;
        }

        if ($to = self::date($request->input('date_to'))) {
            $query->where('created_at', '<=', $to->endOfDay());
            $filtered = true;
        }

        return $filtered;
    }

    private static function date($value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }

    /** One table row, as escaped HTML per cell. */
    private static function row(EmailLog $log): array
    {
        $none = '<span class="text-muted">&mdash;</span>';

        $recipient = ($log->recipient_name ? '<strong>' . e($log->recipient_name) . '</strong>' : '')
            . '<div class="el-sub">' . e($log->recipient_email) . '</div>'
            . (($who = self::roleLabel($log->recipient_role, $log->recipient_division)) ? '<div class="el-sub">' . e($who) . '</div>' : '');

        $sender = $log->actor_name
            ? '<strong>' . e($log->actor_name) . '</strong>'
                . (($who = self::roleLabel($log->actor_role, $log->actor_division)) ? '<div class="el-sub">' . e($who) . '</div>' : '')
            : '<span class="text-muted">System</span>';

        $status = $log->status === EmailLog::SENT
            ? '<span class="badge bg-success el-status">Sent</span>'
            : '<span class="badge bg-danger el-status">Failed</span>'
                . ($log->error ? '<div class="el-error">' . e($log->error) . '</div>' : '');

        // A queued e-mail the worker retried.
        if ($log->attempt > 1) {
            $status .= '<div class="el-sub">Attempt ' . (int) $log->attempt . '</div>';
        }

        // To find it in the sender's mailbox or a bounce.
        if ($log->message_id) {
            $status .= '<div class="el-msgid" title="' . e($log->message_id) . '">' . e($log->message_id) . '</div>';
        }

        return [
            '<span class="el-date">' . e($log->created_at?->format('M d, Y')) . '</span>'
                . '<div class="el-sub">' . e($log->created_at?->format('h:i:s A')) . '</div>',
            $recipient,
            $log->subject ? e($log->subject) : $none,
            $log->record_label ? '<span class="el-record">' . e($log->record_label) . '</span>' : $none,
            $sender,
            $status,
        ];
    }

    /** "Team Lead · HCD", "Applicant", or null. */
    private static function roleLabel(?string $role, ?string $division): ?string
    {
        if (! $role) {
            return null;
        }

        return $division ? "{$role} · {$division}" : $role;
    }
}
