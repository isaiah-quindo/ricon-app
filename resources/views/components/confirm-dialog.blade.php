{{--
    One confirm window for the whole page, included by the layouts. To ask before a form is sent, put these
    on the form or on its submit button:
        data-confirm="Title?"  data-confirm-message="What happens."  data-confirm-label="Delete"  data-confirm-tone="red"
    From JavaScript or Alpine: askToConfirm({ title, message, label, tone }, () => doIt())
    For a button with no form around it, use x-confirm-modal, which looks the same.
--}}
<dialog id="confirm-dialog" aria-labelledby="confirm-dialog-title" aria-describedby="confirm-dialog-message"
    class="w-[calc(100%-2rem)] max-w-md p-0 bg-white rounded-2xl shadow-2xl text-left backdrop:bg-gray-900/60 backdrop:backdrop-blur-sm">
    <div class="p-6 flex items-start gap-4">
        <span data-tone="green" class="w-10 h-10 rounded-full flex items-center justify-center flex-shrink-0 bg-green-100 text-green-600">
            <x-heroicon-o-check class="w-5 h-5" />
        </span>
        <span data-tone="red" class="w-10 h-10 rounded-full flex items-center justify-center flex-shrink-0 bg-red-100 text-red-600">
            <x-heroicon-o-exclamation-triangle class="w-5 h-5" />
        </span>
        <div class="min-w-0">
            <h3 id="confirm-dialog-title" class="font-sans text-base font-bold text-gray-900 break-words"></h3>
            <p id="confirm-dialog-message" class="text-sm text-gray-500 mt-1.5 break-words"></p>
        </div>
    </div>
    {{-- Cancel comes first so it has the focus: the safe choice when the action can't be undone. --}}
    <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex items-center justify-end gap-3">
        <button type="button" data-cancel class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-200 hover:bg-gray-100 rounded-lg transition-colors">Cancel</button>
        <button type="button" data-ok data-tone="green" class="px-4 py-2 text-sm font-medium text-white rounded-lg transition-colors bg-green-600 hover:bg-green-700"></button>
        <button type="button" data-ok data-tone="red" class="px-4 py-2 text-sm font-medium text-white rounded-lg transition-colors bg-red-600 hover:bg-red-700"></button>
    </div>
</dialog>
<script>
    (() => {
        const dialog = document.getElementById('confirm-dialog');
        let action = null;
        let confirmed = null;

        window.askToConfirm = ({ title, message = '', label = 'Confirm', tone = 'green' }, onConfirm) => {
            action = onConfirm;
            dialog.querySelector('#confirm-dialog-title').textContent = title;
            dialog.querySelector('#confirm-dialog-message').textContent = message;
            dialog.querySelectorAll('[data-tone]').forEach(el => el.classList.toggle('hidden', el.dataset.tone !== tone));
            dialog.querySelectorAll('[data-ok]').forEach(el => el.textContent = label);
            dialog.showModal();
        };

        dialog.addEventListener('click', event => {
            const ok = event.target.closest('[data-ok]');
            // A click on the dialog itself is a click on the dark area around the window.
            if (!ok && event.target !== dialog && !event.target.closest('[data-cancel]')) return;
            const run = ok && action;
            dialog.close();
            if (run) run();
        });
        dialog.addEventListener('close', () => action = null);

        document.addEventListener('submit', event => {
            const form = event.target;
            const button = event.submitter;
            const asks = button?.dataset.confirm ? button : form;
            if (!asks.dataset.confirm || confirmed === form) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            const { confirm: title, confirmMessage: message, confirmLabel: label, confirmTone: tone } = asks.dataset;
            askToConfirm({ title, message, label, tone }, () => {
                confirmed = form;
                form.requestSubmit(button);
                confirmed = null;
            });
        }, true);
    })();
</script>
