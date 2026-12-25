<style>
    .vol-input {
        width: 100%;
        min-width: 0;
        border-radius: 0.5rem;
        border: 1px solid #9ca3af;
        background-color: #fff;
        color: #111827;
        padding: 0.75rem 1rem;
        font-size: 1rem;
    }
    select.vol-input { padding-right: 2.5rem; }
    .vol-input:focus { outline: none; border-color: #ea580c; box-shadow: 0 0 0 1px #ea580c; }
    .vol-input::placeholder { color: #6b7280; }
    .vol-option {
        display: flex; align-items: center; gap: 0.625rem;
        background: #fff; border: 1px solid #d1d5db;
        border-radius: 0.5rem; padding: 0.625rem 0.75rem;
        font-size: 1rem; color: #374151; cursor: pointer;
    }
    .vol-option:hover { border-color: #6b7280; }
    .vol-option input { flex: none; border-radius: 0.25rem; border-color: #9ca3af; color: #ea580c; }
    .vol-option input:focus { --tw-ring-color: #ea580c; }
    .vol-option:has(input:checked) { border-color: #ea580c; color: #111827; background: #fff7ed; }
    .vol-option:has(input:disabled) { opacity: 0.5; cursor: not-allowed; }
    .vol-error { display: none; color: #b91c1c; font-size: 1rem; margin-top: 0.375rem; }
    .vol-field-invalid .vol-error { display: block; }
    .vol-field-invalid .vol-option, .vol-field-invalid .vol-input { border-color: #b91c1c; }
</style>
