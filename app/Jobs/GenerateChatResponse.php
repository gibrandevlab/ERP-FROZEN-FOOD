<?php

namespace App\Jobs;

use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Services\DeepSeekService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateChatResponse implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(
        public readonly string $conversationId,
        public readonly string $assistantMessageId,
    ) {}

    public function handle(): void
    {
        $claimed = ChatMessage::query()
            ->whereKey($this->assistantMessageId)
            ->where('conversation_id', $this->conversationId)
            ->where('generation_status', 'pending')
            ->update(['generation_status' => 'processing']);

        if ($claimed !== 1) {
            return;
        }

        $reply = DeepSeekService::chatStream(
            $this->conversationId,
            static fn (string $chunk) => null,
            $this->assistantMessageId,
        );

        $failed = str_starts_with($reply, 'Terjadi kendala pada DeepSeek API')
            || str_starts_with($reply, 'Gagal memulai streaming dari DeepSeek')
            || str_starts_with($reply, 'Format respons dari DeepSeek API tidak valid.')
            || str_starts_with($reply, 'Terjadi kendala koneksi:');

        ChatMessage::query()
            ->whereKey($this->assistantMessageId)
            ->where('conversation_id', $this->conversationId)
            ->update([
                'content' => $reply,
                'generation_status' => $failed ? 'failed' : 'completed',
            ]);

        Conversation::query()->whereKey($this->conversationId)->touch();
    }

    public function failed(?Throwable $exception): void
    {
        ChatMessage::query()
            ->whereKey($this->assistantMessageId)
            ->where('conversation_id', $this->conversationId)
            ->whereIn('generation_status', ['pending', 'processing'])
            ->update([
                'content' => 'Maaf, proses pembuatan jawaban terhenti. Muat ulang halaman untuk melihat status terbaru.',
                'generation_status' => 'failed',
            ]);

        Log::error('Queued AI response generation failed.', [
            'conversation_id' => $this->conversationId,
            'message_id' => $this->assistantMessageId,
            'exception' => $exception?->getMessage(),
        ]);
    }
}
