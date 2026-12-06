<?php

use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Jobs\GenerateChatResponse;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;

new class extends Component {
    public bool $isOpen = false;
    public ?string $activeConversationId = null;
    public string $messageInput = '';
    public ?string $streamingMessageId = null;

    public function mount(): void
    {
        $lastConv = Conversation::forUser(auth()->id())->latest('updated_at')->first();
        if ($lastConv) {
            $this->activeConversationId = $lastConv->id;
        }
    }

    public function toggleWidget(): void
    {
        $this->isOpen = ! $this->isOpen;
        if ($this->isOpen) {
            $this->dispatch('floating-scroll-bottom');
            $this->dispatch('floating-focus-input');
        }
    }

    public function newConversation(): void
    {
        $this->activeConversationId = null;
        $this->messageInput = '';
        $this->streamingMessageId = null;
        $this->dispatch('floating-focus-input');
    }

    #[Computed]
    public function activeConversation()
    {
        if (! $this->activeConversationId) {
            return null;
        }

        return Conversation::with(['messages' => function ($q) {
            $q->with('tokenUsage')->orderBy('created_at', 'asc');
        }])->forUser(auth()->id())->find($this->activeConversationId);
    }

    /**
     * Mengelompokkan pesan dan proses berpikir / kueri database (agar bisa di-hide/unhide).
     */
    #[Computed]
    public function messageGroups(): array
    {
        $messages = $this->activeConversation?->messages ?? collect();
        $groups = [];
        $currentProcess = [];

        foreach ($messages as $msg) {
            if ($msg->isUser()) {
                if (! empty($currentProcess)) {
                    $groups[] = ['type' => 'process', 'items' => $currentProcess];
                    $currentProcess = [];
                }
                $groups[] = ['type' => 'message', 'message' => $msg];
            } elseif ($msg->role === 'tool' || ($msg->role === 'assistant' && $msg->tool_calls_json)) {
                $currentProcess[] = $msg;
            } else {
                if (! empty($currentProcess)) {
                    $groups[] = ['type' => 'process', 'items' => $currentProcess];
                    $currentProcess = [];
                }
                $groups[] = ['type' => 'message', 'message' => $msg];
            }
        }

        if (! empty($currentProcess)) {
            $groups[] = ['type' => 'process', 'items' => $currentProcess];
        }

        return $groups;
    }

    public function sendMessage(?string $submittedMessage = null): void
    {
        $userText = trim($submittedMessage ?? $this->messageInput);
        if (empty($userText)) {
            return;
        }

        // ── Cek kuota token AI sebelum apapun ──────────────────────────────
        $user = auth()->user();
        if (! $user->canUseChatAI()) {
            $this->dispatch('notify', type: 'error', message: $user->chatQuotaErrorMessage() ?: 'Kuota token AI Anda telah habis.');
            return;
        }

        if ($this->hasPendingAssistantMessages) {
            $this->dispatch('notify', type: 'error', message: 'Tunggu sampai AI menyelesaikan jawaban sebelumnya.');
            return;
        }

        $userId = auth()->id();

        if (! $this->activeConversationId) {
            $title = Conversation::generateTitleFromContent($userText, 5);
            $conversation = Conversation::create([
                'user_id' => $userId,
                'title'   => $title,
            ]);
            $this->activeConversationId = $conversation->id;
        } else {
            $conversation = Conversation::forUser($userId)->findOrFail($this->activeConversationId);
            $conversation->touch();
        }

        ChatMessage::create([
            'conversation_id' => $conversation->id,
            'role'            => 'user',
            'content'         => $userText,
        ]);

        $this->messageInput = '';
        $this->dispatch('floating-scroll-bottom');

        $assistantMsg = ChatMessage::create([
            'conversation_id' => $conversation->id,
            'role'            => 'assistant',
            'content'         => '',
            'generation_status' => 'pending',
        ]);

        try {
            GenerateChatResponse::dispatch($conversation->id, $assistantMsg->id);
        } catch (\Throwable $exception) {
            $assistantMsg->update([
                'content' => 'Jawaban belum dapat diproses karena antrean AI tidak tersedia. Coba lagi beberapa saat.',
                'generation_status' => 'failed',
            ]);

            report($exception);
            $this->dispatch('notify', type: 'error', message: 'Antrean AI tidak tersedia. Pesan Anda tersimpan, silakan coba lagi.');
        }

        unset($this->hasPendingAssistantMessages);
        $this->dispatch('floating-scroll-bottom');
    }

    #[Computed]
    public function hasPendingAssistantMessages(): bool
    {
        if ($this->activeConversationId === null) {
            return false;
        }

        ChatMessage::terminateStaleMessages($this->activeConversationId);

        return ChatMessage::query()
            ->where('conversation_id', $this->activeConversationId)
            ->where('role', 'assistant')
            ->whereIn('generation_status', ['pending', 'processing'])
            ->exists();
    }

    #[Computed]
    public function chatAvailability(): array
    {
        $user = auth()->user();
        $allowed = $user->canUseChatAI();

        return [
            'allowed' => $allowed,
            'message' => $allowed ? '' : ($user->chatQuotaErrorMessage() ?: 'Akses chat AI Anda tidak tersedia.'),
        ];
    }

    public function sendSuggestedPrompt(string $prompt): void
    {
        $this->messageInput = $prompt;
        $this->sendMessage();
    }
}; ?>

<div
    class="select-none"
    x-data="floatingChatEngine()"
    x-init="initWidget()"
    @floating-scroll-bottom.window="scrollBottom()"
    @chat-pending-floating-message="pendingUserMessage = $event.detail.message"
>

    {{-- ========================================================================= --}}
    {{-- FLOATING TRIGGER BUBBLE (DRAGGABLE KE MANA SAJA)                          --}}
    {{-- ========================================================================= --}}
    <div
        x-show="!$wire.isOpen"
        x-ref="triggerBtn"
        @mousedown="startBtnDrag($event)"
        @touchstart.passive="startBtnTouchDrag($event)"
        class="fixed z-40 touch-none"
        :style="`left: ${btnX}px; top: ${btnY}px; transition: ${isDraggingBtn ? 'none' : 'box-shadow 0.2s, transform 0.15s'};`"
    >
        <button
            @click="handleBtnClick($event)"
            type="button"
            class="group relative flex items-center gap-2.5 py-3 px-4 rounded-full bg-gradient-to-r from-[#244e49] via-[#244e49] to-[#17343d] hover:from-[#17343d] hover:to-[#17343d] text-white shadow-none   active:scale-95 border-2 border-white cursor-grab active:cursor-grabbing transition-all"
            title="Tahan & geser untuk memindahkan, klik untuk buka chat"
        >
            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-white/20 text-white font-extrabold text-xs">
                ✨
            </span>
            <span class="text-xs font-extrabold tracking-wide hidden sm:inline">
                Tanya AI
            </span>
            <span class="absolute -top-1 -right-1 flex h-3.5 w-3.5">
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-[#527c70] opacity-75"></span>
                <span class="relative inline-flex rounded-full h-3.5 w-3.5 bg-[#527c70] border-2 border-white"></span>
            </span>
        </button>
    </div>

    {{-- ========================================================================= --}}
    {{-- DRAGGABLE & RESIZABLE FLOATING CHAT CARD                                  --}}
    {{-- ========================================================================= --}}
    @if($isOpen)
        <div
            x-ref="chatCard"
            class="fixed z-50 flex flex-col rounded-lg border border-[#dce1de]/90 bg-white/95 shadow-none  backdrop-blur-2xl overflow-hidden animate-fadeIn"
            :style="`left: ${cardX}px; top: ${cardY}px; width: ${cardW}px; height: ${cardH}px; min-width: 300px; min-height: 380px; max-width: calc(100vw - 20px); max-height: calc(100vh - 20px);`"
        >
            {{-- Header Card (Drag Handle) --}}
            <div
                @mousedown="startCardDrag($event)"
                @touchstart.passive="startCardTouchDrag($event)"
                class="px-4 py-3 bg-gradient-to-r from-[#244e49] via-[#244e49] to-[#17343d] text-white flex items-center justify-between gap-2 shrink-0 shadow-none cursor-move select-none"
                title="Tahan & geser header ini untuk memindahkan kartu"
            >
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="w-7 h-7 rounded-lg bg-white/20 flex items-center justify-center font-bold text-xs shrink-0">AI</span>
                    <div class="min-w-0">
                        <h4 class="font-extrabold text-xs sm:text-sm truncate">
                            {{ $this->activeConversation ? $this->activeConversation->title : 'Asisten AI KULKAS' }}
                        </h4>
                        <div class="flex items-center gap-1.5 text-[10px] text-[#e8efeb]">
                            <span class="w-1.5 h-1.5 rounded-full bg-[#527c70] animate-pulse"></span>
                            <span>DeepSeek Sliding Window</span>
                        </div>
                    </div>
                </div>

                {{-- Action Tools: New, Size Toggle, Maximize, Close --}}
                <div class="flex items-center gap-1 shrink-0" @mousedown.stop @touchstart.stop>
                    {{-- Percakapan Baru --}}
                    <button
                        wire:click="newConversation"
                        type="button"
                        class="p-1.5 rounded-lg text-[#e8efeb] hover:text-white hover:bg-white/15 transition-colors"
                        title="Percakapan Baru (+)"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                    </button>

                    {{-- Quick Size Preset (Compact / Medium / Large) --}}
                    <button
                        @click="cycleSizePreset()"
                        type="button"
                        class="p-1.5 rounded-lg text-[#e8efeb] hover:text-white hover:bg-white/15 transition-colors"
                        title="Ganti Ukuran Card (Compact / Normal / Lebar)"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"/></svg>
                    </button>

                    {{-- Maximize ke Fullscreen Route --}}
                    <a
                        href="{{ $activeConversationId ? route('chat.index', $activeConversationId) : route('chat.index') }}"
                        wire:navigate
                        class="p-1.5 rounded-lg text-[#e8efeb] hover:text-white hover:bg-white/15 transition-colors"
                        title="Buka Layar Penuh (Fullscreen Mode)"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                    </a>

                    {{-- Minimize / Tutup --}}
                    <button
                        wire:click="toggleWidget"
                        type="button"
                        class="p-1.5 rounded-lg text-[#e8efeb] hover:text-white hover:bg-white/15 transition-colors"
                        title="Minimize ke Tombol Floating"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            </div>

            {{-- Message Body --}}
            <div id="floating-chat-scroll" class="flex-1 overflow-y-auto p-3.5 space-y-3.5 bg-[#f5f6f3]/50 scrollbar-thin scrollbar-thumb-[#dce1de]" @if($this->hasPendingAssistantMessages) wire:poll.3s @endif>
                @php $activeConv = $this->activeConversation; @endphp

                @if(! $activeConv || $activeConv->messages->isEmpty())
                    <div class="py-8 px-2 text-center space-y-4">
                        <div class="w-12 h-12 mx-auto rounded-lg bg-[#e8efeb]/70 text-[#315b50] flex items-center justify-center shadow-none">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        </div>
                        <div>
                            <p class="text-xs font-extrabold text-[#344950]">Ada yang bisa dibantu?</p>
                            <p class="text-[11px] text-[#64747a] mt-0.5">Tanya seputar stok gudang, penjualan, atau supplier.</p>
                        </div>

                        <div class="space-y-1.5 text-left">
                            <button
                                wire:click="sendSuggestedPrompt('Tolong cek stok produk yang mau habis')"
                                type="button"
                                class="w-full p-2 rounded-lg border border-[#dce1de] bg-white hover:bg-[#f5f6f3] text-[11px] font-semibold text-[#344950] hover:text-[#17343d] transition-all text-left truncate flex items-center gap-2"
                            >
                                <span>📦</span>
                                <span class="truncate">Cek stok produk menipis</span>
                            </button>
                            <button
                                wire:click="sendSuggestedPrompt('Bagaimana ringkasan keuangan dan laba?')"
                                type="button"
                                class="w-full p-2 rounded-lg border border-[#dce1de] bg-white hover:bg-[#f5f6f3] text-[11px] font-semibold text-[#344950] hover:text-[#17343d] transition-all text-left truncate flex items-center gap-2"
                            >
                                <span>📊</span>
                                <span class="truncate">Ringkasan kas dan laba</span>
                            </button>
                        </div>
                    </div>
                @else
                    @foreach($this->messageGroups as $index => $group)
                        @if($group['type'] === 'process')
                            {{-- CARD PROSES BERPIKIR & KUERI DATABASE FLOATING (BISA HIDE & UNHIDE) --}}
                            <div wire:key="float-proc-{{ $index }}" x-data="{ open: false }" class="my-1.5 pl-8">
                                <button
                                    @click="open = !open"
                                    type="button"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-semibold bg-[#f5f6f3]/90 hover:bg-[#e8efeb] text-[#17343d] border border-[#dce1de]/80 transition-all shadow-xs"
                                    :title="open ? 'Sembunyikan proses' : 'Lihat proses AI'"
                                >
                                    <span class="w-1.5 h-1.5 rounded-full bg-[#244e49] animate-pulse"></span>
                                    <span class="font-bold">Proses ERP ({{ count($group['items']) }} aksi)</span>
                                    <span class="text-[9px] font-bold" x-text="open ? 'Sembunyikan ▴' : 'Lihat ▸'"></span>
                                </button>
                                <div x-show="open" x-transition.duration.200ms class="mt-1.5 space-y-1.5 pl-2 border-l border-[#dce1de] ml-2">
                                    @foreach($group['items'] as $item)
                                        @if($item->role === 'assistant' && $item->tool_calls_json)
                                            @php
                                                $toolCalls = json_decode($item->tool_calls_json, true) ?: [];
                                            @endphp
                                            @foreach($toolCalls as $call)
                                                @php
                                                    $args = json_decode($call['function']['arguments'] ?? '{}', true) ?: [];
                                                    $desc = $args['description'] ?? 'Membaca data ERP...';
                                                @endphp
                                                <div class="text-[10px] text-[#17343d] bg-[#f5f6f3]/90 border border-[#dce1de]/80 rounded-lg px-2 py-1">
                                                    🌐 {{ $desc }}
                                                </div>
                                            @endforeach
                                        @elseif($item->role === 'tool')
                                            <details class="text-[10px] text-[#52646a] bg-white border border-[#dce1de] rounded-lg px-2 py-1">
                                                <summary class="font-medium cursor-pointer select-none">
                                                    📦 Hasil Kueri
                                                </summary>
                                                <pre class="mt-1 text-[9px] bg-[#17343d] text-[#527c70] p-1.5 rounded font-mono max-h-32 overflow-x-auto whitespace-pre-wrap">{{ $item->content }}</pre>
                                            </details>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        @else
                            @php $msg = $group['message']; @endphp
                            <div wire:key="float-msg-{{ $msg->id }}" @if($msg->isUser()) x-show="pendingUserMessage !== @js($msg->content)" @endif class="flex {{ $msg->isUser() ? 'justify-end' : 'justify-start' }} gap-2 w-full">
                                <div class="{{ $msg->isUser() ? 'w-max max-w-[88%] flex-none' : 'min-w-0 w-fit max-w-[88%]' }} break-words rounded-2xl px-3 py-2 text-left text-xs {{ $msg->isUser() ? 'bg-[#244e49] text-white rounded-tr-sm' : 'bg-white text-[#344950] border border-[#dce1de]/80 rounded-tl-sm shadow-none' }} leading-relaxed">
                                    @if($msg->isUser())
                                        <div class="text-left whitespace-pre-wrap font-sans">
                                            {{ $msg->content }}
                                        </div>
                                    @else
                                        @if(in_array($msg->generation_status, ['pending', 'processing'], true))
                                            <div class="flex items-center gap-1.5 text-[#64747a]" role="status" aria-live="polite">
                                                <span class="w-1.5 h-1.5 rounded-full bg-[#244e49] animate-bounce"></span>
                                                <span class="w-1.5 h-1.5 rounded-full bg-[#244e49] animate-bounce [animation-delay:0.2s]"></span>
                                                <span class="w-1.5 h-1.5 rounded-full bg-[#244e49] animate-bounce [animation-delay:0.4s]"></span>
                                                <span class="text-[10px] font-semibold">{{ $msg->generation_status === 'pending' ? 'Menunggu antrean AI...' : 'AI sedang menyusun jawaban...' }}</span>
                                            </div>
                                        @elseif($streamingMessageId === $msg->id)
                                            <div
                                                x-data="{
                                                    rawText: '',
                                                    observer: null,
                                                    init() {
                                                        const target = this.$refs.rawStreamFloat;
                                                        const output = this.$refs.streamOutputFloat;
                                                        if (target && output) {
                                                            const updateMarkdown = () => {
                                                                const text = target.textContent || '';
                                                                if (typeof marked !== 'undefined') {
                                                                    output.innerHTML = marked.parse(text);
                                                                } else {
                                                                    output.textContent = text;
                                                                }
                                                            };
                                                            this.observer = new MutationObserver(updateMarkdown);
                                                            this.observer.observe(target, { childList: true, characterData: true, subtree: true });
                                                            updateMarkdown();
                                                        }
                                                    },
                                                    destroy() {
                                                        if (this.observer) this.observer.disconnect();
                                                    }
                                                }"
                                                class="relative"
                                            >
                                                <span x-ref="rawStreamFloat" class="hidden" wire:stream="stream-float-msg-{{ $msg->id }}">{{ $msg->content }}</span>
                                                <div x-ref="streamOutputFloat" class="markdown-content break-words text-xs"></div>
                                                <span class="inline-block w-1.5 h-3 bg-[#244e49] animate-pulse ml-0.5 align-middle rounded-xs"></span>
                                            </div>
                                        @else
                                            <div class="markdown-content break-words text-xs">
                                                {!! Str::markdown($msg->content) !!}
                                            </div>
                                        @endif
                                    @endif
                                </div>

                                {{-- Token Badge mini (hanya admin, hanya pesan AI) --}}
                                @if(!$msg->isUser() && $msg->role === 'assistant' && auth()->user()->is_admin && $msg->tokenUsage)
                                    @php $tu = $msg->tokenUsage; $ratio = $tu->prompt_tokens > 0 ? round(($tu->cache_hit_tokens / $tu->prompt_tokens) * 100) : 0; @endphp
                                    <div class="flex items-center gap-1 mt-0.5 ml-0.5">
                                        <span class="inline-flex items-center rounded-full bg-[#eef2ee] border border-[#dce1de] px-1.5 py-0.5 text-[8px] font-semibold text-[#64747a]">
                                            {{ number_format($tu->total_tokens) }} tk
                                        </span>
                                        @if($tu->cache_hit_tokens > 0)
                                            <span class="inline-flex items-center rounded-full bg-[#e8efeb] border border-[#b7d4ce] px-1.5 py-0.5 text-[8px] font-semibold text-[#2f6b5c]">⚡{{ $ratio }}%</span>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        @endif
                    @endforeach
                @endif

                <template x-if="pendingUserMessage">
                    <div class="flex justify-end gap-2 w-full">
                        <div class="w-fit max-w-[88%] break-words rounded-2xl rounded-tr-sm bg-[#244e49] px-3 py-2 text-left text-xs text-white leading-relaxed">
                            <span class="whitespace-pre-wrap" x-text="pendingUserMessage"></span>
                        </div>
                        <div class="w-6 h-6 rounded-lg bg-[#1d3d45] text-white flex items-center justify-center shrink-0 font-bold text-[10px]">
                            {{ strtoupper(substr(auth()->user()->name ?? 'U', 0, 1)) }}
                        </div>
                    </div>
                </template>

                {{-- Loader Typing --}}
                <div wire:loading wire:target="sendMessage, sendSuggestedPrompt" class="flex items-center gap-2 text-[11px] text-[#64747a]" x-show="!$wire.streamingMessageId">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#244e49] animate-bounce"></span>
                    <span class="w-1.5 h-1.5 rounded-full bg-[#244e49] animate-bounce [animation-delay:0.2s]"></span>
                    <span class="w-1.5 h-1.5 rounded-full bg-[#244e49] animate-bounce [animation-delay:0.4s]"></span>
                    <span>AI sedang berpikir...</span>
                </div>
            </div>

            {{-- Input Mini Form & Bottom Resize Handle --}}
            <div class="p-2.5 bg-white border-t border-[#dce1de] shrink-0 relative">
                @php($chatAvailability = $this->chatAvailability)
                @if(! $chatAvailability['allowed'])
                    <p class="mb-2 rounded-lg border border-[#e5c7c1] bg-[#fbf1ef] px-2.5 py-2 text-[10px] text-[#8c4942]" role="status">
                        {{ $chatAvailability['message'] }}
                    </p>
                @endif
                <form
                    @submit.prevent="submitMessage()"
                    class="flex items-center gap-1.5 bg-[#f5f6f3] border border-[#dce1de] rounded-lg p-1 focus-within:border-[#527c70] focus-within:ring-1 focus-within:ring-[#527c70]"
                    x-data="{
                        sending: false,
                        init() {
                            this.$nextTick(() => this.$refs.floatInput?.focus());
                        },
                        async submitMessage() {
                            const text = this.$refs.floatInput.value.trim();
                            if (!text || this.sending) return;

                            this.sending = true;
                            this.$dispatch('chat-pending-floating-message', { message: text });
                            this.$refs.floatInput.value = '';
                            this.$nextTick(() => this.$dispatch('floating-scroll-bottom'));

                            try {
                                await this.$wire.sendMessage(text);
                            } finally {
                                this.$dispatch('chat-pending-floating-message', { message: '' });
                                this.sending = false;
                            }
                        }
                    }"
                    @floating-focus-input.window="$refs.floatInput?.focus()"
                >
                    <input
                        x-ref="floatInput"
                        type="text"
                        wire:model="messageInput"
                        :disabled="sending || $wire.streamingMessageId !== null || @js(! $chatAvailability['allowed'] || $this->hasPendingAssistantMessages)"
                        placeholder="{{ ! $chatAvailability['allowed'] ? $chatAvailability['message'] : ($this->hasPendingAssistantMessages ? 'AI sedang memproses...' : 'Ketik pesan...') }}"
                        class="w-full text-xs px-2 py-1.5 bg-transparent border-0 focus:outline-none focus:ring-0 text-[#344950] placeholder-[#9aa6a3] disabled:opacity-60"
                    />
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        :disabled="sending || $wire.streamingMessageId !== null || @js(! $chatAvailability['allowed'] || $this->hasPendingAssistantMessages)"
                        class="h-8 w-8 rounded-lg bg-[#244e49] hover:bg-[#17343d] text-white flex items-center justify-center shrink-0 shadow-none disabled:opacity-50"
                    >
                        <svg class="w-3.5 h-3.5 transform rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                    </button>
                </form>

                {{-- Resize Handle Gripper (Pojok Kanan Bawah untuk Mengatur Ukuran) --}}
                <div
                    @mousedown.stop="startResize($event)"
                    @touchstart.stop.passive="startTouchResize($event)"
                    class="absolute bottom-1 right-1 w-4 h-4 cursor-se-resize flex items-end justify-end p-0.5 text-[#71817f] hover:text-[#315b50] touch-none"
                    title="Tarik untuk memperbesar / memperkecil ukuran card"
                >
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 19H13m6-6H7"/></svg>
                </div>
            </div>
        </div>
    @endif
</div>

<script>
    function floatingChatEngine() {
        return {
            pendingUserMessage: '',
            // Posisi tombol trigger
            btnX: window.innerWidth - 135,
            btnY: window.innerHeight - 130,
            isDraggingBtn: false,
            btnStartX: 0,
            btnStartY: 0,
            btnInitialX: 0,
            btnInitialY: 0,
            btnMoved: false,

            // Posisi dan ukuran kartu chat
            cardX: Math.max(15, window.innerWidth - 425),
            cardY: Math.max(15, window.innerHeight - 565),
            cardW: 400,
            cardH: 520,
            isDraggingCard: false,
            cardStartX: 0,
            cardStartY: 0,
            cardInitialX: 0,
            cardInitialY: 0,

            // Resize state
            isResizing: false,
            resizeStartX: 0,
            resizeStartY: 0,
            resizeInitialW: 0,
            resizeInitialH: 0,

            initWidget() {
                // Load posisi tersimpan jika ada
                const savedPos = localStorage.getItem('riza_floating_chat_pos');
                if (savedPos) {
                    try {
                        const p = JSON.parse(savedPos);
                        if (p.btnX && p.btnX < window.innerWidth) this.btnX = p.btnX;
                        if (p.btnY && p.btnY < window.innerHeight) this.btnY = p.btnY;
                        if (p.cardX && p.cardX < window.innerWidth) this.cardX = p.cardX;
                        if (p.cardY && p.cardY < window.innerHeight) this.cardY = p.cardY;
                        if (p.cardW) this.cardW = Math.min(window.innerWidth - 20, Math.max(300, p.cardW));
                        if (p.cardH) this.cardH = Math.min(window.innerHeight - 20, Math.max(380, p.cardH));
                    } catch(e) {}
                }

                // Global pointer listener untuk drag & resize yang responsif
                window.addEventListener('mousemove', (e) => this.onMouseMove(e));
                window.addEventListener('mouseup', () => this.onMouseUp());
                window.addEventListener('touchmove', (e) => this.onTouchMove(e), { passive: false });
                window.addEventListener('touchend', () => this.onTouchEnd());

                window.addEventListener('resize', () => {
                    this.clampPositions();
                });
            },

            clampPositions() {
                this.btnX = Math.max(10, Math.min(window.innerWidth - 130, this.btnX));
                this.btnY = Math.max(10, Math.min(window.innerHeight - 70, this.btnY));
                this.cardX = Math.max(10, Math.min(window.innerWidth - this.cardW - 10, this.cardX));
                this.cardY = Math.max(10, Math.min(window.innerHeight - this.cardH - 10, this.cardY));
                this.saveState();
            },

            saveState() {
                localStorage.setItem('riza_floating_chat_pos', JSON.stringify({
                    btnX: this.btnX,
                    btnY: this.btnY,
                    cardX: this.cardX,
                    cardY: this.cardY,
                    cardW: this.cardW,
                    cardH: this.cardH
                }));
            },

            scrollBottom() {
                this.$nextTick(() => {
                    const el = document.getElementById('floating-chat-scroll');
                    if (el) el.scrollTop = el.scrollHeight;
                });
            },

            // --- DRAG TRIGGER BUTTON ---
            startBtnDrag(e) {
                if (e.button !== 0) return;
                this.isDraggingBtn = true;
                this.btnMoved = false;
                this.btnStartX = e.clientX;
                this.btnStartY = e.clientY;
                this.btnInitialX = this.btnX;
                this.btnInitialY = this.btnY;
            },
            startBtnTouchDrag(e) {
                const touch = e.touches[0];
                this.isDraggingBtn = true;
                this.btnMoved = false;
                this.btnStartX = touch.clientX;
                this.btnStartY = touch.clientY;
                this.btnInitialX = this.btnX;
                this.btnInitialY = this.btnY;
            },
            handleBtnClick(e) {
                if (!this.btnMoved) {
                    this.$wire.toggleWidget();
                }
            },

            // --- DRAG CHAT CARD ---
            startCardDrag(e) {
                if (e.button !== 0) return;
                this.isDraggingCard = true;
                this.cardStartX = e.clientX;
                this.cardStartY = e.clientY;
                this.cardInitialX = this.cardX;
                this.cardInitialY = this.cardY;
            },
            startCardTouchDrag(e) {
                const touch = e.touches[0];
                this.isDraggingCard = true;
                this.cardStartX = touch.clientX;
                this.cardStartY = touch.clientY;
                this.cardInitialX = this.cardX;
                this.cardInitialY = this.cardY;
            },

            // --- RESIZE CHAT CARD ---
            startResize(e) {
                if (e.button !== 0) return;
                this.isResizing = true;
                this.resizeStartX = e.clientX;
                this.resizeStartY = e.clientY;
                this.resizeInitialW = this.cardW;
                this.resizeInitialH = this.cardH;
            },
            startTouchResize(e) {
                const touch = e.touches[0];
                this.isResizing = true;
                this.resizeStartX = touch.clientX;
                this.resizeStartY = touch.clientY;
                this.resizeInitialW = this.cardW;
                this.resizeInitialH = this.cardH;
            },

            cycleSizePreset() {
                if (this.cardW <= 350) {
                    this.cardW = 420;
                    this.cardH = 540;
                } else if (this.cardW <= 450) {
                    this.cardW = Math.min(window.innerWidth - 40, 620);
                    this.cardH = Math.min(window.innerHeight - 40, 680);
                } else {
                    this.cardW = 340;
                    this.cardH = 460;
                }
                this.clampPositions();
            },

            onMouseMove(e) {
                if (this.isDraggingBtn) {
                    const dx = e.clientX - this.btnStartX;
                    const dy = e.clientY - this.btnStartY;
                    if (Math.abs(dx) > 4 || Math.abs(dy) > 4) this.btnMoved = true;
                    this.btnX = Math.max(10, Math.min(window.innerWidth - 130, this.btnInitialX + dx));
                    this.btnY = Math.max(10, Math.min(window.innerHeight - 70, this.btnInitialY + dy));
                }
                if (this.isDraggingCard) {
                    const dx = e.clientX - this.cardStartX;
                    const dy = e.clientY - this.cardStartY;
                    this.cardX = Math.max(10, Math.min(window.innerWidth - this.cardW - 10, this.cardInitialX + dx));
                    this.cardY = Math.max(10, Math.min(window.innerHeight - this.cardH - 10, this.cardInitialY + dy));
                }
                if (this.isResizing) {
                    const dx = e.clientX - this.resizeStartX;
                    const dy = e.clientY - this.resizeStartY;
                    this.cardW = Math.min(window.innerWidth - this.cardX - 10, Math.max(300, this.resizeInitialW + dx));
                    this.cardH = Math.min(window.innerHeight - this.cardY - 10, Math.max(380, this.resizeInitialH + dy));
                }
            },

            onMouseUp() {
                if (this.isDraggingBtn || this.isDraggingCard || this.isResizing) {
                    this.isDraggingBtn = false;
                    this.isDraggingCard = false;
                    this.isResizing = false;
                    this.saveState();
                }
            },

            onTouchMove(e) {
                if (this.isDraggingBtn || this.isDraggingCard || this.isResizing) {
                    e.preventDefault();
                    const touch = e.touches[0];
                    if (this.isDraggingBtn) {
                        const dx = touch.clientX - this.btnStartX;
                        const dy = touch.clientY - this.btnStartY;
                        if (Math.abs(dx) > 4 || Math.abs(dy) > 4) this.btnMoved = true;
                        this.btnX = Math.max(10, Math.min(window.innerWidth - 130, this.btnInitialX + dx));
                        this.btnY = Math.max(10, Math.min(window.innerHeight - 70, this.btnInitialY + dy));
                    }
                    if (this.isDraggingCard) {
                        const dx = touch.clientX - this.cardStartX;
                        const dy = touch.clientY - this.cardStartY;
                        this.cardX = Math.max(10, Math.min(window.innerWidth - this.cardW - 10, this.cardInitialX + dx));
                        this.cardY = Math.max(10, Math.min(window.innerHeight - this.cardH - 10, this.cardInitialY + dy));
                    }
                    if (this.isResizing) {
                        const dx = touch.clientX - this.resizeStartX;
                        const dy = touch.clientY - this.resizeStartY;
                        this.cardW = Math.min(window.innerWidth - this.cardX - 10, Math.max(300, this.resizeInitialW + dx));
                        this.cardH = Math.min(window.innerHeight - this.cardY - 10, Math.max(380, this.resizeInitialH + dy));
                    }
                }
            },

            onTouchEnd() {
                this.onMouseUp();
            }
        };
    }
</script>
