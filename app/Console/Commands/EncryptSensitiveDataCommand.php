<?php

namespace App\Console\Commands;

use App\Casts\SafeEncryptedString;
use App\Models\TicketComment;
use App\Models\TicketGenderDetail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class EncryptSensitiveDataCommand extends Command
{
    protected $signature = 'security:encrypt-sensitive-data';

    protected $description = 'Cifra en reposo (AES-256) los registros legados en texto plano de expedientes de Género y comentarios de seguimiento.';

    public function handle(): int
    {
        $genderUpdated = 0;

        DB::table('ticket_gender_details')->orderBy('id')->chunkById(100, function ($rows) use (&$genderUpdated) {
            foreach ($rows as $row) {
                $updates = [];

                foreach (TicketGenderDetail::ENCRYPTED_COLUMNS as $column) {
                    $raw = $row->{$column} ?? null;
                    if (is_string($raw) && $raw !== '' && ! SafeEncryptedString::isEncryptedPayload($raw)) {
                        $updates[$column] = Crypt::encryptString($raw);
                    }
                }

                $rawExtra = $row->extra_attributes ?? null;
                if (is_string($rawExtra) && $rawExtra !== '' && ! SafeEncryptedString::isEncryptedPayload($rawExtra)) {
                    $updates['extra_attributes'] = Crypt::encryptString($rawExtra);
                }

                if ($updates !== []) {
                    DB::table('ticket_gender_details')->where('id', $row->id)->update($updates);
                    $genderUpdated++;
                }
            }
        });

        $commentsUpdated = 0;

        DB::table('ticket_comments')->orderBy('id')->chunkById(100, function ($rows) use (&$commentsUpdated) {
            foreach ($rows as $row) {
                $raw = $row->body ?? null;
                if (is_string($raw) && $raw !== '' && ! SafeEncryptedString::isEncryptedPayload($raw)) {
                    DB::table('ticket_comments')
                        ->where('id', $row->id)
                        ->update(['body' => Crypt::encryptString($raw)]);
                    $commentsUpdated++;
                }
            }
        });

        $this->info("Cifrado completado: {$genderUpdated} expedientes de género y {$commentsUpdated} comentarios protegidos con AES-256.");

        return self::SUCCESS;
    }
}
