<?php

namespace App\Services;

use App\Models\AttendanceImport;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Throwable;

class AttendanceMailboxImporter
{
    public function __construct(private AttendanceCsvImporter $csvImporter)
    {
    }

    public function importUnread(): array
    {
        if (!function_exists('imap_open')) {
            return [
                'ok' => false,
                'message' => 'PHP IMAP extension is not enabled on this hosting package.',
                'imports' => [],
            ];
        }

        $mailbox = $this->mailboxString();
        $username = env('ATTENDANCE_MAIL_USERNAME', 'cc@isoadmin.co.za');
        $password = env('ATTENDANCE_MAIL_PASSWORD');

        if (!$password) {
            return [
                'ok' => false,
                'message' => 'ATTENDANCE_MAIL_PASSWORD is missing from .env.',
                'imports' => [],
            ];
        }

        $imap = @imap_open($mailbox, $username, $password);
        if (!$imap) {
            return [
                'ok' => false,
                'message' => 'Could not open attendance mailbox: ' . imap_last_error(),
                'imports' => [],
            ];
        }

        $emails = imap_search($imap, 'UNSEEN') ?: [];
        $imports = [];
        $processedMessages = [];
        $kept = 0;

        foreach ($emails as $messageNumber) {
            $overview = imap_fetch_overview($imap, $messageNumber, 0)[0] ?? null;
            $structure = imap_fetchstructure($imap, $messageNumber);
            $attachments = $this->extractCsvAttachments($imap, $messageNumber, $structure);

            if (empty($attachments)) {
                continue;
            }

            $result = $this->importAttachments($attachments, [
                'source' => 'email',
                'source_identifier' => Str::limit((string) ($overview->message_id ?? ('msg-' . $messageNumber)), 250, ''),
                'received_from' => Str::limit((string) ($overview->from ?? ''), 250, ''),
                'received_subject' => isset($overview->subject) ? Str::limit(imap_utf8((string) $overview->subject), 250, '') : null,
                'received_at' => $this->receivedAt($overview->date ?? null),
                'imported_by' => null,
            ]);

            $imports = array_merge($imports, $result['imports']);
            if ($result['complete']) {
                $processedMessages[] = $messageNumber;
            } else {
                $kept++;
            }
        }

        $deleteProcessed = filter_var(env('ATTENDANCE_DELETE_PROCESSED', true), FILTER_VALIDATE_BOOL);
        if ($deleteProcessed) {
            foreach ($processedMessages as $messageNumber) {
                imap_delete($imap, $messageNumber);
            }
            if (!empty($processedMessages)) {
                imap_expunge($imap);
            }
        } else {
            foreach ($processedMessages as $messageNumber) {
                imap_setflag_full($imap, (string) $messageNumber, '\\Seen');
            }
        }

        imap_close($imap);

        return [
            'ok' => true,
            'message' => count($imports) . ' CSV attachment(s) read from the mailbox.'
                . ($kept > 0 ? ' ' . $kept . ' email(s) were kept in the mailbox because not every row could be imported. See Import History.' : ''),
            'imports' => $imports,
            'kept' => $kept,
        ];
    }

    /**
     * Imports one email's CSV files. "complete" is only true when every file
     * was read and every row matched an employee: only then may the email be
     * deleted, because it is the only copy of the rows that were skipped.
     *
     * @param  array<int, array{filename: string, content: string}>  $attachments
     * @return array{imports: array<int, AttendanceImport>, complete: bool}
     */
    public function importAttachments(array $attachments, array $meta): array
    {
        $imports = [];
        $complete = $attachments !== [];

        foreach ($attachments as $attachment) {
            $fileMeta = $meta + ['filename' => $attachment['filename']];

            try {
                $import = $this->csvImporter->importString($attachment['content'], $fileMeta);
            } catch (Throwable $e) {
                // One unreadable file must not stop the other emails.
                report($e);
                $import = AttendanceImport::create($fileMeta + [
                    'status' => 'failed',
                    'notes' => 'The file could not be imported because of an unexpected error. The details are in the site log.',
                ]);
            }

            if (!$import->isComplete()) {
                $complete = false;
                $import->update(['notes' => trim($import->notes . ' ' . AttendanceImport::EMAIL_KEPT)]);
            }
            $imports[] = $import;
        }

        return ['imports' => $imports, 'complete' => $complete];
    }

    private function receivedAt(?string $date): Carbon
    {
        try {
            return $date ? Carbon::parse($date) : now();
        } catch (Throwable) {
            return now();
        }
    }

    private function mailboxString(): string
    {
        $host = env('ATTENDANCE_MAIL_HOST', 'mail.isoadmin.co.za');
        $port = env('ATTENDANCE_MAIL_PORT', 993);
        $encryption = strtolower((string) env('ATTENDANCE_MAIL_ENCRYPTION', 'ssl'));
        $folder = env('ATTENDANCE_MAILBOX', 'INBOX');

        $flags = '/imap';
        if ($encryption === 'ssl') {
            $flags .= '/ssl';
        } elseif ($encryption === 'tls') {
            $flags .= '/tls';
        } else {
            $flags .= '/notls';
        }

        return '{' . $host . ':' . $port . $flags . '}' . $folder;
    }

    private function extractCsvAttachments($imap, int $messageNumber, $structure): array
    {
        $attachments = [];
        $this->walkParts($imap, $messageNumber, $structure, '', $attachments);

        return $attachments;
    }

    private function walkParts($imap, int $messageNumber, $part, string $partNumber, array &$attachments): void
    {
        if (!$part) {
            return;
        }

        if (isset($part->parts) && is_array($part->parts)) {
            foreach ($part->parts as $index => $subPart) {
                $nextPartNumber = $partNumber === '' ? (string) ($index + 1) : $partNumber . '.' . ($index + 1);
                $this->walkParts($imap, $messageNumber, $subPart, $nextPartNumber, $attachments);
            }
            return;
        }

        $filename = $this->filenameFromPart($part);
        if (!$filename || strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'csv') {
            return;
        }

        $body = imap_fetchbody($imap, $messageNumber, $partNumber ?: '1');
        if ((int) ($part->encoding ?? 0) === 3) {
            $body = base64_decode($body);
        } elseif ((int) ($part->encoding ?? 0) === 4) {
            $body = quoted_printable_decode($body);
        }

        $attachments[] = [
            'filename' => $filename,
            'content' => $body,
        ];
    }

    private function filenameFromPart($part): ?string
    {
        foreach (['dparameters', 'parameters'] as $property) {
            if (!empty($part->{$property})) {
                foreach ($part->{$property} as $parameter) {
                    $attribute = strtolower((string) ($parameter->attribute ?? ''));
                    if (in_array($attribute, ['filename', 'name'], true)) {
                        return (string) ($parameter->value ?? '');
                    }
                }
            }
        }

        return null;
    }
}
