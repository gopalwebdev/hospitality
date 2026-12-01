{{--
    A Livewire request that fails on the server would otherwise open the raw
    error page in a modal over the panel. Show a toast instead; an expired
    session (419) keeps Livewire's own "refresh the page?" prompt.

    The toast is drawn in the browser on purpose. Filament's notifications are
    rendered by a Livewire request, and with the server failing that request
    fails too, which would raise another toast, and another.
--}}
<script nonce="{{ Vite::cspNonce() }}">
    (() => {
        const showFailureToast = () => {
            document.getElementById('request-failure-toast')?.remove();

            const toast = document.createElement('div');
            toast.id = 'request-failure-toast';
            toast.setAttribute('role', 'alert');
            toast.style.cssText = [
                'position: fixed', 'top: 1rem', 'right: 1rem', 'z-index: 60',
                'display: flex', 'gap: 0.75rem', 'align-items: flex-start',
                'width: min(24rem, calc(100vw - 2rem))', 'padding: 1rem',
                'border-radius: 0.75rem', 'border: 1px solid var(--gray-200)',
                'background: white', 'color: var(--gray-950)',
                'box-shadow: 0 10px 30px rgb(0 0 0 / 0.15)', 'font-size: 0.875rem',
            ].join(';');

            if (document.documentElement.classList.contains('dark')) {
                toast.style.background = 'var(--gray-900)';
                toast.style.borderColor = 'var(--gray-700)';
                toast.style.color = 'white';
            }

            toast.innerHTML = `
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="var(--danger-500)" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex-shrink: 0">
                    <circle cx="12" cy="12" r="9"></circle><path d="M12 8v4m0 4h.01"></path>
                </svg>
                <div style="flex: 1">
                    <p style="margin: 0; font-weight: 600">Something went wrong</p>
                    <p style="margin: 0.25rem 0 0; opacity: 0.75">That did not go through. Please try again in a moment.</p>
                </div>
                <button type="button" aria-label="Close" style="background: none; border: 0; padding: 0; cursor: pointer; color: inherit; opacity: 0.6; font-size: 1.25rem; line-height: 1">&times;</button>
            `;

            toast.querySelector('button').addEventListener('click', () => toast.remove());
            document.body.appendChild(toast);
            setTimeout(() => toast.remove(), 8000);
        };

        const register = () => {
            window.Livewire.interceptRequest(({ onError }) => {
                onError(({ response, preventDefault }) => {
                    if (!response || response.status === 419) {
                        return;
                    }

                    preventDefault();
                    showFailureToast();
                });
            });
        };

        if (window.Livewire?.interceptRequest) {
            register();
        } else {
            document.addEventListener('livewire:init', register, { once: true });
        }
    })();
</script>
