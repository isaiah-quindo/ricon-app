<script>
    // Stops a fourth role from being picked. The server checks this too.
    document.querySelectorAll('[data-max]').forEach((group) => {
        const boxes = [...group.querySelectorAll('input')];
        const update = () => {
            const full = boxes.filter((box) => box.checked).length >= Number(group.dataset.max);
            boxes.forEach((box) => box.disabled = full && ! box.checked);
        };
        group.addEventListener('change', update);
        update();
    });
</script>
