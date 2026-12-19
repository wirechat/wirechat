@use('Wirechat\Wirechat\Helpers\Helper')
@use('Wirechat\Wirechat\Facades\Wirechat')

@php
$primaryColor = isset($this->panel()->getColors()['primary']) ? $this->panel()->getColors()['primary'][500] : 'oklch(0.623 0.214 259.815)';
$hasEmojiPicker= $this->panel()->hasEmojiPicker();
$chatShellClass = trim('w-full transition wc-scrollbar-theme bg-[var(--wc-light-primary)] dark:bg-[var(--wc-dark-primary)] overflow-hidden h-full relative '.$this->getUiClass());
$chatShellStyles = trim(implode(' ', array_filter([
    'contain:content;',
    $this->getUiStyles(),
])));
@endphp


@if($hasEmojiPicker)
@assets
    <style>
        emoji-picker {
            width: 100% !important;
            height: 100%;
        }

        /* Emoji picker configuration */
        emoji-picker {
            --background: none !important;
            --border-radius: 12px;
            --input-border-color: rgb(229 229 229);
            --input-padding: 0.45rem;
            --outline-color: none;
            --outline-size: 1px;
            --num-columns: 8;
            /* Mobile-first default */
            --emoji-padding: 0.7rem;
            --emoji-size: 1.5rem;
            /* Smaller size for mobile */
            --border-color: none;
            --indicator-color: #9ca3af;
        }


        @media screen and (min-width: 600px) {
            emoji-picker {
                --num-columns: 10;
                /* Increase columns for larger screens */
                --emoji-size: 1.8rem;
                /* Larger size for desktop */
            }
        }

        @media screen and (min-width: 900px) {
            emoji-picker {
                --num-columns: 16;
                /* Increase columns for larger screens */
                --emoji-size: 1.9rem;
                /* Larger size for desktop */
            }
        }
        /* Dark mode using prefers-color-scheme */
        @media (prefers-color-scheme: dark) {
            emoji-picker {
                --background: none !important;
                --input-border-color: var(--wc-dark-border);
                --outline-color: none;
                --outline-size: 1px;
                --border-color: none;
                --input-font-color: white;
                --indicator-color: var(--wc-dark-accent);
                --button-hover-background: var(--wc-dark-accent);
            }
        }


        /* Ensure dark mode takes precedence */
        .dark emoji-picker {
            --background: none !important;
            --input-border-color: var(--wc-dark-border);
            --outline-color: none;
            --outline-size: 1px;
            --border-color: none;
            --input-font-color: white;
            --indicator-color: var(--wc-dark-accent);
            --button-hover-background: var(--wc-dark-accent);
        }
    </style>

@endassets
@endif

<div x-data="{
    initializing: true,
    conversationId:@js($conversation->id),
    conversationElement: document.getElementById('conversation'),
    loadEmojiPicker() {
        if (!document.head.querySelector('script[src=\'https://cdn.jsdelivr.net/npm/emoji-picker-element@^1/index.js\']')) {
            let script = document.createElement('script');
            script.type = 'module';
            script.async = true; // Load asynchronously
            script.src = 'https://cdn.jsdelivr.net/npm/emoji-picker-element@^1/index.js';
            document.head.appendChild(script);
        }
    },
    stopRealtimeSync: null,
    startRealtimeSync() {
        const connector = window.Echo?.connector;
        const connection = connector?.pusher?.connection;
        let timer;

        const schedule = () => {
            if (document.visibilityState !== 'visible') return;

            clearTimeout(timer);
            timer = setTimeout(() => this.$wire.resyncConversation(), 250);
        };

        let stopConnectionListener;

        if (typeof connector?.onConnectionChange === 'function') {
            stopConnectionListener = connector.onConnectionChange(status => {
                if (status === 'connected') schedule();
            });
        } else if (connection) {
            connection.bind('connected', schedule);
            stopConnectionListener = () => connection.unbind('connected', schedule);
        }

        window.addEventListener('online', schedule);
        document.addEventListener('visibilitychange', schedule);

        this.stopRealtimeSync = () => {
            stopConnectionListener?.();
            window.removeEventListener('online', schedule);
            document.removeEventListener('visibilitychange', schedule);
            clearTimeout(timer);
        };
    },
    destroy() {
        this.stopRealtimeSync?.();
    },
    get isWidget() {

        return $wire.widget == true;
    }
}"

 x-init="
    @if($this->panel()->hasBroadcasting())
        startRealtimeSync();
    @endif

    setTimeout(() => {

        requestAnimationFrame(() => {
            initializing = false;
            $wire.dispatch('focus-input-field');
            @if($hasEmojiPicker)
            loadEmojiPicker();
            @endif
            {{-- if (isWidget) { --}}
                //NotifyListeners about chat opened
                $wire.dispatch('chat-opened',{conversation:conversationId});
            {{-- } --}}
        });

    }, 120);



"
    class="{{ $chatShellClass }}"
    style="{{ $chatShellStyles }}">

    <div class=" flex flex-col  grow h-full   relative ">
        {{-- ---------- --}}
        {{-- --Header-- --}}
        {{-- ---------- --}}
        @include('wirechat::livewire.chat.partials.header', [ 'conversation' => $conversation, 'receiver' => $receiver])
        {{-- ---------- --}}
        {{-- -Body----- --}}
        {{-- ---------- --}}
        @include('wirechat::livewire.chat.partials.body', [ 'conversation' => $conversation, 'authParticipant' => $authParticipant, 'loadedMessages' => $loadedMessages, 'isPrivate' => $conversation->isPrivate(), 'isGroup' => $conversation->isGroup(), 'receiver' => $receiver])
        {{-- ---------- --}}
        {{-- -Footer--- --}}
        {{-- ---------- --}}
        @include('wirechat::livewire.chat.partials.footer', [ 'conversation' => $conversation, 'authParticipant' => $authParticipant, 'media' => $media, 'files' => $files, 'replyMessage' => $replyMessage])

    </div>
    {{-- Widget mode keeps a single shared drawer in the widget shell so chat refreshes do not tear it down. --}}
    @unless($this->isWidget())
        <livewire:wirechat.chat.drawer />
    @endunless

    @script

    <script>
      {{-- These are handing in the public/wirechat/js/sw.js--}}
        window.addEventListener('load', () => {
            if (navigator.serviceWorker.controller) {
                navigator.serviceWorker.controller.postMessage({
                    type: 'REGISTER_CHAT',
                    tag: '{{$this->panel()->getId()}}-wirechat-tab'
                });
            }
        });

    </script>
    @endscript
</div>
