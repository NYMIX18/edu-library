const chatLog = document.querySelector('#support-chat');
const chatForm = document.querySelector('[data-support-chat-form]');
const chatInput = document.querySelector('[data-chat-input]');

if (chatLog) {
    chatLog.scrollTop = chatLog.scrollHeight;
}

document.querySelectorAll('[data-chat-suggestion]').forEach((suggestion) => {
    suggestion.addEventListener('click', () => {
        if (!chatInput) return;
        chatInput.value = suggestion.dataset.chatSuggestion || '';
        chatInput.focus();
        chatInput.dispatchEvent(new Event('input', { bubbles: true }));
    });
});

if (chatInput) {
    const resizeInput = () => {
        chatInput.style.height = 'auto';
        chatInput.style.height = `${Math.min(chatInput.scrollHeight, 132)}px`;
    };

    chatInput.addEventListener('input', resizeInput);
    chatInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey && !event.isComposing && chatForm) {
            event.preventDefault();
            chatForm.requestSubmit();
        }
    });
}

chatForm?.addEventListener('submit', () => {
    const sendButton = chatForm.querySelector('.chat-send-button');
    if (!sendButton) return;
    sendButton.disabled = true;
    sendButton.querySelector('span').textContent = 'Sending…';
    chatForm.setAttribute('aria-busy', 'true');
});
