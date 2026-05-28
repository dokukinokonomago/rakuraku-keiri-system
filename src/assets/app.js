document.addEventListener('DOMContentLoaded', () => {
    const expenseInput = document.querySelector('[data-expense-description]');
    const categorySelect = document.querySelector('[data-expense-category]');
    const hintPanel = document.querySelector('[data-expense-hint]');
    const hintMessage = document.querySelector('[data-expense-hint-message]');
    const hintCategory = document.querySelector('[data-expense-hint-category]');
    const hintAccount = document.querySelector('[data-expense-hint-account]');
    const suggestedAccountInput = document.querySelector('[data-suggested-account]');
    const rawHints = document.body.dataset.expenseHints;

    if (expenseInput && categorySelect && hintPanel && rawHints) {
        const hints = JSON.parse(rawHints);

        const applyHint = () => {
            const text = expenseInput.value.toLowerCase();
            const matched = hints.find((hint) => hint.keywords.some((keyword) => text.includes(keyword.toLowerCase())));

            if (!matched) {
                hintPanel.classList.add('hidden');
                return;
            }

            categorySelect.value = matched.category;
            suggestedAccountInput.value = matched.account;
            hintCategory.textContent = matched.friendly;
            hintAccount.textContent = matched.account;
            hintMessage.textContent = matched.message;
            hintPanel.classList.remove('hidden');
        };

        expenseInput.addEventListener('input', applyHint);
    }

    document.querySelectorAll('[data-print-page]').forEach((button) => {
        button.addEventListener('click', () => window.print());
    });
});
