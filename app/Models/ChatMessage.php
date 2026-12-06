<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ChatMessage extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'conversation_id',
        'role',
        'content',
        'tool_call_id',
        'tool_calls_json',
        'generation_status',
    ];

    /**
     * Casting atribut.
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * Relasi ke sesi percakapan.
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * Relasi ke catatan token usage untuk pesan ini (jika peran assistant).
     */
    public function tokenUsage()
    {
        return $this->hasOne(TokenUsage::class, 'message_id');
    }

    /**
     * Accessor session_id (alias untuk conversation_id).
     */
    public function getSessionIdAttribute(): string
    {
        return $this->conversation_id;
    }

    /**
     * Cek apakah role adalah user.
     */
    public function isUser(): bool
    {
        return $this->role === 'user';
    }

    /**
     * Cek apakah role adalah assistant.
     */
    public function isAssistant(): bool
    {
        return $this->role === 'assistant';
    }

    /**
     * Cek apakah role adalah system.
     */
    public function isSystem(): bool
    {
        return $this->role === 'system';
    }

    /**
     * Hentikan otomatis pesan assistant yang terjebak di antrean terlalu lama.
     */
    public static function terminateStaleMessages(
        ?string $conversationId = null,
        int $pendingTimeoutSeconds = 90,
        int $processingTimeoutSeconds = 300,
    ): int {
        $pendingCutoff = now()->subSeconds($pendingTimeoutSeconds);
        $processingCutoff = now()->subSeconds($processingTimeoutSeconds);

        $staleQuery = self::query()
            ->where('role', 'assistant')
            ->when($conversationId !== null, fn ($q) => $q->where('conversation_id', $conversationId))
            ->where(function ($query) use ($pendingCutoff, $processingCutoff) {
                $query->where(function ($q) use ($pendingCutoff) {
                    $q->where('generation_status', 'pending')
                        ->where('updated_at', '<=', $pendingCutoff);
                })->orWhere(function ($q) use ($processingCutoff) {
                    $q->where('generation_status', 'processing')
                        ->where('updated_at', '<=', $processingCutoff);
                });
            });

        $staleIds = $staleQuery->pluck('id');

        if ($staleIds->isEmpty()) {
            return 0;
        }

        $updated = self::query()
            ->whereIn('id', $staleIds)
            ->whereIn('generation_status', ['pending', 'processing'])
            ->update([
                'content' => 'Maaf, antrean AI melebihi batas waktu dan dihentikan otomatis. Silakan kirim ulang pesan Anda.',
                'generation_status' => 'failed',
                'updated_at' => now(),
            ]);

        if (config('queue.default') === 'database') {
            foreach ($staleIds as $messageId) {
                DB::table('jobs')
                    ->where('payload', 'like', '%' . $messageId . '%')
                    ->delete();
            }
        }

        Log::warning('Terminated stale AI chat queue messages.', [
            'conversation_id' => $conversationId,
            'message_ids' => $staleIds->all(),
            'updated_count' => $updated,
        ]);

        return $updated;
    }
}
