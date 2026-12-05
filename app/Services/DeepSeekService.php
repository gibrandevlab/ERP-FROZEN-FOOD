<?php

namespace App\Services;

use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\TokenUsage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DeepSeekService
{
    /**
     * Menyusun system prompt statis dan ringkas agar prefix-nya konsisten untuk context caching.
     */
    public static function getStaticSystemPrompt(): string
    {
        return <<<'PROMPT'
Kamu adalah KULKAS AI, asisten ERP frozen food untuk staf gudang, purchasing, finance, dan owner. Bantu analisis stok, penjualan, pembelian, supplier, arus kas, dan PR berdasarkan data; jangan mengarang angka.

## Jawaban
- Profesional, ringkas, langsung ke inti. Sapaan atau pertanyaan umum dijawab singkat.
- Maksimal 1-2 emoji. Gunakan tabel untuk lebih dari 3 baris data.

## Database
- Gunakan `query_database` untuk pertanyaan yang membutuhkan data. Hanya SELECT; jangan SELECT *, pilih kolom seperlunya, agregasikan ringkasan, dan batasi daftar dengan LIMIT 10-15.
- Jangan akses `users.password` atau `users.recovery_phrase`. Jika tabel/kolom tidak tersedia, jelaskan error; jangan mengasumsikan skema migration sudah aktif.
- Skema utama:
  - `users`: id, name, email, is_admin.
  - `categories`: id, name, slug, description, user_id.
  - `products`: id, category_id, user_id, name, sku, description, price, wholesale_price, wholesale_min_qty, cost, min_stock, unit, image, is_active, lead_time, deleted_at.
  - `locations`: id, name, description, is_active, user_id; `stocks`: product_id, location_id, quantity (stok saat ini per kombinasi produk/lokasi).
  - `suppliers`: id, name, phone, address, description, is_active, deleted_at (tidak ada email).
  - `customers`: id, name, phone, type (`seller`/`non_seller`), user_id (tidak ada address).
  - `ledgers`: id, type (`income`/`expense`), title, amount (rupiah), payment_status (`paid`/`unpaid`), due_date, date, reference, product_id, location_id, quantity, stock_movement, customer_id, supplier_id, description, user_id, updated_by, deleted_at.
  - `ledger_items`: ledger_id, product_id, location_id, product_name, location_name, quantity, unit_price.
  - `purchase_requests`: ticket_number, product_id, location_id, supplier_id, requested_qty, received_qty, status (`pending`/`approved`/`rejected`/`purchased`/`completed`), requested_by, request_notes, reviewed_by, purchased_by, received_by, rejection_reason, reviewed_at, purchased_at, received_at, invoice_number, proof_image, total_cost, ledger_id, deleted_at.
- `ledgers.type` hanya `income` (penjualan/pemasukan) atau `expense` (pembelian/pengeluaran), bukan `in`/`out`; tanggal transaksi adalah `ledgers.date`, bukan `transaction_date`.
- Selalu filter `ledgers.deleted_at IS NULL`. Transaksi baru menyimpan rincian di `ledger_items`; data lama/PR bisa memakai kolom legacy `ledgers.product_id`, `location_id`, `quantity`, `stock_movement`. Jangan hitung transaksi dua kali. Untuk detail transaksi join `ledger_items` ke `ledgers`; jangan SUM `ledgers.amount` setelah join detail karena nominal header akan berulang. `reference` tidak dijamin unik.

## Restock / SPK
- Untuk rekomendasi, prioritas, atau jumlah restock, wajib panggil `get_restock_recommendations`; jangan hitung ulang melalui SQL. Teruskan `target_days` 1-365 jika disebut, selain itu gunakan 30.
- Sampaikan hasil dari field tool (`rank`, `score`, `priority`, `current_stock`, `sold_last_30_days`, `lead_time_days`, `target_stock`, `recommended_buy`). Jika `results_truncated` true, sebutkan hanya 20 prioritas teratas yang ditampilkan; jika tak ada rekomendasi, katakan demikian.
PROMPT;
    }

    /**
     * Membangun payload JSON untuk API DeepSeek menggunakan teknik Sliding Window Memory.
     *
     * @param string $conversationId ID Percakapan (UUID)
     * @param string|null $customSystemPrompt (Opsional) Override atau tambahan system prompt
     * @param bool $includeTools Sertakan tool definitions untuk Function Calling
     * @return array Payload siap serialize ke JSON untuk DeepSeek API
     */
    public static function buildDeepSeekPayload(string $conversationId, ?string $customSystemPrompt = null, bool $includeTools = false): array
    {
        $conversation = Conversation::find($conversationId);
        $maxMessages = (int) config('deepseek.max_context_messages', 10);
        $model = config('deepseek.model', 'deepseek-chat');
        $temperature = (float) config('deepseek.temperature', 0.2);

        // 1. Siapkan System Prompt Utama di urutan paling atas (Index 0)
        $systemContent = self::getStaticSystemPrompt();
        if ($customSystemPrompt) {
            $systemContent .= "\n\n" . trim($customSystemPrompt);
        }

        $messagesPayload = [
            [
                'role' => 'system',
                'content' => $systemContent,
            ],
        ];

        // 2. Ambil maksimal N pesan percakapan TERAKHIR dari database (Sliding Window)
        // Hanya ambil percakapan bersih (user & assistant final answer) agar konteks efisien dan valid
        if ($conversation) {
            $recentMessages = ChatMessage::where('conversation_id', $conversationId)
                ->where('role', '!=', 'system')
                ->where('role', '!=', 'tool')
                ->where('content', '!=', '[Tool Call Request]')
                ->where('content', '!=', '')
                ->latest('created_at')
                ->take($maxMessages)
                ->get()
                ->reverse()
                ->values();

            foreach ($recentMessages as $msg) {
                $messagesPayload[] = [
                    'role'    => $msg->role,
                    'content' => $msg->content,
                ];
            }
        }

        $payload = [
            'model'       => $model,
            'messages'    => $messagesPayload,
            'stream'      => false,
            'temperature' => $temperature,
            'max_tokens'  => (int) config('deepseek.max_tokens', 1200),
        ];

        // 3. Tambahkan tool definitions jika diminta (Function Calling)
        if ($includeTools) {
            $payload['tools'] = [
                DatabaseQueryTool::getToolDefinition(),
                SpkRecommendationTool::getToolDefinition(),
            ];
            $payload['tool_choice'] = 'auto';
        }

        return $payload;
    }

    /**
     * Memanggil DeepSeek API secara Real-time Streaming (Server-Sent Events).
     * Menerima callback $onChunk untuk setiap token/kata yang dialirkan ke frontend Livewire.
     *
     * @param string $conversationId UUID percakapan
     * @param callable $onChunk Callback fn(string $chunk)
     * @param string|null $assistantMessageId (Opsional) ID pesan ChatMessage untuk ditautkan ke token_usages
     * @return string Konten lengkap hasil streaming
     */
    public static function chatStream(string $conversationId, callable $onChunk, ?string $assistantMessageId = null): string
    {
        $apiKey = config('deepseek.api_key');
        $baseUrl = rtrim(config('deepseek.base_url', 'https://api.deepseek.com'), '/');
        $verifySsl = (bool) config('deepseek.verify_ssl', false);
        $aggregatedUsage = [];

        // Fallback jika API Key belum diisi: Stream mock response ramah
        if (empty($apiKey) || $apiKey === 'your_deepseek_api_key_here') {
            $fallbackText = "Halo! Saya Asisten AI KULKAS.\n\n" .
                "Koneksi DeepSeek API saat ini belum dikonfigurasi. Silakan masukkan `DEEPSEEK_API_KEY` Anda di file `.env` untuk menghubungkan asisten ke database ERP secara langsung.";

            $words = preg_split('/(\s+)/u', $fallbackText, -1, PREG_SPLIT_DELIM_CAPTURE);
            $accumulated = '';
            foreach ($words as $w) {
                $accumulated .= $w;
                $onChunk($w);
                usleep(15000); // 15ms per chunk
            }
            return $accumulated;
        }

        try {
            // FASE 1: Tool Calling Loop (Non-stream pre-check)
            // Memeriksa apakah AI perlu menjalankan kueri database terlebih dahulu
            $payload = self::buildDeepSeekPayload($conversationId, null, true);
            $maxToolLoops = 5;

            for ($loop = 0; $loop < $maxToolLoops; $loop++) {
                $httpClient = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type'  => 'application/json',
                ])->timeout(60);

                if (! $verifySsl) {
                    $httpClient = $httpClient->withoutVerifying();
                }

                $response = $httpClient->post("{$baseUrl}/chat/completions", $payload);

                if ($response->failed()) {
                    if ($aggregatedUsage !== []) {
                        self::logTokenUsage($conversationId, $assistantMessageId, $aggregatedUsage, config('deepseek.model', 'deepseek-chat'));
                        $aggregatedUsage = [];
                    }

                    $statusCode = $response->status();
                    $errorMsg = $response->json()['error']['message'] ?? $response->body();
                    $msg = "Terjadi kendala pada DeepSeek API [HTTP {$statusCode}]: {$errorMsg}";
                    $onChunk($msg);
                    return $msg;
                }

                $data = $response->json();
                $aggregatedUsage = self::accumulateUsage($aggregatedUsage, $data['usage'] ?? null);
                $choice = $data['choices'][0] ?? null;

                if (! $choice) {
                    if ($aggregatedUsage !== []) {
                        self::logTokenUsage($conversationId, $assistantMessageId, $aggregatedUsage, config('deepseek.model', 'deepseek-chat'));
                        $aggregatedUsage = [];
                    }

                    $msg = "Format respons dari DeepSeek API tidak valid.";
                    $onChunk($msg);
                    return $msg;
                }

                $finishReason = $choice['finish_reason'] ?? 'stop';
                $message = $choice['message'] ?? [];

                // Jika AI meminta tool call (misal: query_database)
                if ($finishReason === 'tool_calls' && ! empty($message['tool_calls'])) {
                    $toolCalls = $message['tool_calls'];

                    $payload['messages'][] = [
                        'role'       => 'assistant',
                        'content'    => $message['content'] ?? null,
                        'tool_calls' => $toolCalls,
                    ];

                    ChatMessage::create([
                        'conversation_id' => $conversationId,
                        'role'            => 'assistant',
                        'content'         => '[Tool Call Request]',
                        'tool_calls_json' => json_encode($toolCalls),
                    ]);

                    foreach ($toolCalls as $toolCall) {
                        $toolCallId = $toolCall['id'];
                        $functionName = $toolCall['function']['name'] ?? '';
                        $functionArgs = json_decode($toolCall['function']['arguments'] ?? '{}', true);

                        $toolResultContent = '';
                        if ($functionName === 'query_database') {
                            $sql = $functionArgs['sql'] ?? '';
                            $description = $functionArgs['description'] ?? 'Kueri database AI';

                            Log::info('[AI Tool Streaming] query_database', [
                                'conversation_id' => $conversationId,
                                'sql'             => $sql,
                            ]);

                            $queryResult = DatabaseQueryTool::executeReadOnly($sql, $description);
                            $toolResultContent = DatabaseQueryTool::formatResultForAI($queryResult);
                        } elseif ($functionName === 'get_restock_recommendations') {
                            Log::info('[AI Tool Streaming] get_restock_recommendations', [
                                'conversation_id' => $conversationId,
                                'target_days' => $functionArgs['target_days'] ?? 30,
                            ]);

                            $toolResultContent = SpkRecommendationTool::execute($functionArgs);
                        } else {
                            $toolResultContent = json_encode([
                                'status'  => 'error',
                                'message' => "Tool '{$functionName}' tidak dikenal.",
                            ]);
                        }

                        ChatMessage::create([
                            'conversation_id' => $conversationId,
                            'role'            => 'tool',
                            'content'         => $toolResultContent,
                            'tool_call_id'    => $toolCallId,
                        ]);

                        $payload['messages'][] = [
                            'role'         => 'tool',
                            'tool_call_id' => $toolCallId,
                            'content'      => $toolResultContent,
                        ];
                    }

                    // Lanjut periksa respons berikutnya dari AI setelah eksekusi tool
                    continue;
                }

                // Jika AI sudah memberikan jawaban teks akhir (selesai mengeksekusi tool atau tanpa tool)
                $finalDirectContent = $message['content'] ?? '';
                if (! empty($finalDirectContent)) {
                    if ($aggregatedUsage !== []) {
                        self::logTokenUsage(
                            $conversationId,
                            $assistantMessageId,
                            $aggregatedUsage,
                            config('deepseek.model', 'deepseek-chat')
                        );
                        $aggregatedUsage = [];
                    }

                    // Sanitasi teks jika ada tag DSML yang bocor
                    $finalDirectContent = preg_replace('/<[｜|]DSML[｜|].*?<\/[｜|]DSML[｜|]\s*calls>/s', '', $finalDirectContent);
                    $finalDirectContent = trim($finalDirectContent);

                    // STREAMING LOKAL HALUS: Mengeliminasi panggilan API kedua!
                    // Menghemat 50% token dan mencegah Cache Miss akibat modifikasi payload
                    $words = preg_split('/(\s+)/u', $finalDirectContent, -1, PREG_SPLIT_DELIM_CAPTURE);
                    $accumulated = '';
                    foreach ($words as $w) {
                        $accumulated .= $w;
                        $onChunk($w);
                        usleep(10000); // 10ms per chunk untuk efek live streaming yang mulus
                    }

                    return $accumulated;
                }

                // Jika respons kosong, lanjut ke streaming fallback
                break;
            }

            // FASE 2: REAL-TIME STREAMING KE BROWSER (HANYA JIKA BELUM ADA KONTEN)
            // Tetap pertahankan struktur payload yang identik agar tidak memicu Cache Miss
            $streamPayload = $payload;
            $streamPayload['stream'] = true;
            $streamPayload['stream_options'] = ['include_usage' => true];

            $httpStream = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type'  => 'application/json',
                'Accept'        => 'text/event-stream',
            ]);

            if (! $verifySsl) {
                $httpStream = $httpStream->withoutVerifying();
            }

            $streamResponse = $httpStream->withOptions(['stream' => true])
                ->send('POST', "{$baseUrl}/chat/completions", [
                    'body' => json_encode($streamPayload),
                ]);

            if ($streamResponse->failed()) {
                if ($aggregatedUsage !== []) {
                    self::logTokenUsage($conversationId, $assistantMessageId, $aggregatedUsage, config('deepseek.model', 'deepseek-chat'));
                    $aggregatedUsage = [];
                }

                $err = "Gagal memulai streaming dari DeepSeek [HTTP " . $streamResponse->status() . "].";
                $onChunk($err);
                return $err;
            }

            $stream = $streamResponse->toPsrResponse()->getBody();
            $buffer = '';
            $fullContent = '';

            while (! $stream->eof()) {
                $chunk = $stream->read(128);
                $buffer .= $chunk;

                while (($newlinePos = strpos($buffer, "\n")) !== false) {
                    $line = trim(substr($buffer, 0, $newlinePos));
                    $buffer = substr($buffer, $newlinePos + 1);

                    if (str_starts_with($line, 'data: ')) {
                        $dataStr = trim(substr($line, 6));
                        if ($dataStr === '[DONE]') {
                            break 2;
                        }

                        $json = json_decode($dataStr, true);
                        if (is_array($json)) {
                            $aggregatedUsage = self::accumulateUsage($aggregatedUsage, $json['usage'] ?? null);
                        }

                        $delta = $json['choices'][0]['delta']['content'] ?? '';

                        if ($delta !== '') {
                            $fullContent .= $delta;
                            $onChunk($delta);
                        }
                    }
                }
            }

            // Sanitasi hasil respons: bersihkan tag DSML jika ada yang bocor dari DeepSeek
            $fullContent = preg_replace('/<[｜|]DSML[｜|].*?<\/[｜|]DSML[｜|]\s*calls>/s', '', $fullContent);
            $fullContent = trim($fullContent);

            if ($aggregatedUsage !== []) {
                self::logTokenUsage(
                    $conversationId,
                    $assistantMessageId,
                    $aggregatedUsage,
                    config('deepseek.model', 'deepseek-chat')
                );
                $aggregatedUsage = [];
            }

            return $fullContent;

        } catch (\Throwable $e) {
            if ($aggregatedUsage !== []) {
                self::logTokenUsage($conversationId, $assistantMessageId, $aggregatedUsage, config('deepseek.model', 'deepseek-chat'));
            }

            Log::error('[DeepSeek Streaming Exception] ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            $errMsg = "Terjadi kendala koneksi: " . $e->getMessage();
            $onChunk($errMsg);
            return $errMsg;
        }
    }

    /**
     * Memanggil DeepSeek API secara Synchronous (Non-streaming) dan mengembalikan respons beserta metadata token.
     *
     * @param string $conversationId UUID percakapan
     * @param string|null $assistantMessageId ID pesan ChatMessage assistant untuk ditautkan ke token_usages
     * @return array ['content' => string, 'token_usage' => TokenUsage|null]
     */
    public static function chat(string $conversationId, ?string $assistantMessageId = null): array
    {
        $accumulated = '';
        $accumulated = self::chatStream($conversationId, function (string $chunk) use (&$accumulated) {
            $accumulated .= $chunk;
        }, $assistantMessageId);

        $tokenUsage = $assistantMessageId
            ? TokenUsage::where('message_id', $assistantMessageId)->first()
            : TokenUsage::where('conversation_id', $conversationId)->latest()->first();

        return [
            'content'     => $accumulated,
            'token_usage' => $tokenUsage,
        ];
    }

    /**
     * Combine usage from every API request made for one assistant reply.
     */
    private static function accumulateUsage(array $total, mixed $usage): array
    {
        if (! is_array($usage) || $usage === []) {
            return $total;
        }

        $promptTokens = max(0, (int) ($usage['prompt_tokens'] ?? 0));
        $completionTokens = max(0, (int) ($usage['completion_tokens'] ?? 0));
        $cacheHit = max(0, (int) ($usage['prompt_cache_hit_tokens'] ?? $usage['prompt_tokens_details']['cached_tokens'] ?? 0));
        $cacheMiss = max(0, (int) ($usage['prompt_cache_miss_tokens'] ?? max(0, $promptTokens - $cacheHit)));

        $total['prompt_tokens'] = ($total['prompt_tokens'] ?? 0) + $promptTokens;
        $total['completion_tokens'] = ($total['completion_tokens'] ?? 0) + $completionTokens;
        $total['total_tokens'] = ($total['total_tokens'] ?? 0) + max(
            0,
            (int) ($usage['total_tokens'] ?? ($promptTokens + $completionTokens))
        );
        $total['prompt_cache_hit_tokens'] = ($total['prompt_cache_hit_tokens'] ?? 0) + $cacheHit;
        $total['prompt_cache_miss_tokens'] = ($total['prompt_cache_miss_tokens'] ?? 0) + $cacheMiss;

        return $total;
    }

    /**
     * Menyimpan rincian token usage dari objek response DeepSeek ke database.
     */
    public static function logTokenUsage(string $conversationId, ?string $messageId, ?array $usage, string $model = 'deepseek-chat'): ?TokenUsage
    {
        if (empty($usage)) {
            return null;
        }

        $promptTokens = (int) ($usage['prompt_tokens'] ?? 0);
        $completionTokens = (int) ($usage['completion_tokens'] ?? 0);
        $totalTokens = (int) ($usage['total_tokens'] ?? ($promptTokens + $completionTokens));
        $cacheHit = (int) ($usage['prompt_cache_hit_tokens'] ?? ($usage['prompt_tokens_details']['cached_tokens'] ?? 0));
        $cacheMiss = (int) ($usage['prompt_cache_miss_tokens'] ?? max(0, $promptTokens - $cacheHit));

        try {
            return TokenUsage::create([
                'conversation_id'   => $conversationId,
                'message_id'        => $messageId,
                'prompt_tokens'     => $promptTokens,
                'completion_tokens' => $completionTokens,
                'total_tokens'      => $totalTokens,
                'cache_hit_tokens'  => $cacheHit,
                'cache_miss_tokens' => $cacheMiss,
                'model'             => $model,
            ]);
        } catch (\Throwable $e) {
            Log::warning('[Token Usage Log Error] ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Membangun payload JSON untuk keperluan debugging / inspeksi Sliding Window.
     */
    public static function buildInspectorPayload(string $conversationId): array
    {
        return self::buildDeepSeekPayload($conversationId, null, false);
    }
}
