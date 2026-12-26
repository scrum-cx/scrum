function el(tag, className = '', text = null) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== null) node.textContent = text;
    return node;
}

function initMessagesApp() {
    const app = document.getElementById('messages-app');
    if (!app) return;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const feedUrl = app.dataset.feedUrl;
    const storeUrl = app.dataset.storeUrl;
    const pollStoreUrl = app.dataset.pollStoreUrl;
    const dmRecipientId = app.dataset.dmId || '';

    const messageList = document.getElementById('messages-list');
    const emptyState = document.getElementById('messages-empty-state');
    const scrollContainer = document.getElementById('messages-scroll-area');
    const composerForm = document.getElementById('message-composer-form');
    const bodyInput = document.getElementById('message-body-input');
    const fileInput = document.getElementById('message-attachment-input');
    const fileChip = document.getElementById('message-file-chip');
    const fileChipName = document.getElementById('message-file-chip-name');
    const fileClearBtn = document.getElementById('message-file-clear');
    const errorBox = document.getElementById('message-error-box');
    const sendBtn = document.getElementById('message-send-btn');

    const pollToggleBtn = document.getElementById('poll-toggle-btn');
    const pollPanel = document.getElementById('poll-composer-panel');
    const pollForm = document.getElementById('poll-composer-form');
    const pollQuestionInput = document.getElementById('poll-question-input');
    const pollOptionsContainer = document.getElementById('poll-options-container');
    const pollAddOptionBtn = document.getElementById('poll-add-option-btn');
    const pollCancelBtn = document.getElementById('poll-cancel-btn');

    let lastMessageId = Number(app.dataset.lastMessageId || 0);
    const messageElements = new Map();
    const pollElements = new Map();

    const showError = (msg) => {
        if (!errorBox) return;
        errorBox.textContent = msg;
        errorBox.classList.remove('hidden');
    };

    const clearError = () => {
        if (!errorBox) return;
        errorBox.textContent = '';
        errorBox.classList.add('hidden');
    };

    const updateEmptyState = () => {
        if (!emptyState) return;
        emptyState.classList.toggle('hidden', messageElements.size > 0);
    };

    const scrollToBottom = () => {
        if (scrollContainer) {
            scrollContainer.scrollTop = scrollContainer.scrollHeight;
        }
    };

    const renderPollContent = (pollCard, poll) => {
        pollCard.innerHTML = '';

        const header = el('div', 'mb-2.5 flex items-center justify-between gap-2');
        header.appendChild(el('span', 'text-[10px] font-bold uppercase tracking-wider text-indigo-700 bg-indigo-50 px-2 py-0.5 rounded-full', 'Poll'));
        header.appendChild(el('span', 'text-[11px] font-medium text-slate-500', `${poll.total_votes} ${poll.total_votes === 1 ? 'vote' : 'votes'}`));
        pollCard.appendChild(header);

        pollCard.appendChild(el('p', 'mb-3 text-sm font-bold text-slate-900', poll.question));

        const optionsWrap = el('div', 'space-y-2');
        poll.options.forEach((opt) => {
            const isSelected = Number(poll.user_option_id) === Number(opt.id);
            const btn = el(
                'button',
                `relative w-full overflow-hidden rounded-lg border px-3 py-2 text-left text-xs transition cursor-pointer ${
                    isSelected
                        ? 'border-teal-600 bg-teal-50/70 ring-1 ring-teal-600/30'
                        : 'border-slate-200 bg-white hover:border-teal-400'
                }`
            );
            btn.type = 'button';

            const bar = el(
                'div',
                `absolute inset-y-0 left-0 transition-all ${isSelected ? 'bg-teal-200/60' : 'bg-slate-100'}`
            );
            bar.style.width = `${opt.percent}%`;
            btn.appendChild(bar);

            const content = el('div', 'relative flex items-center justify-between gap-2');
            const label = el('span', `font-semibold ${isSelected ? 'text-teal-900' : 'text-slate-800'}`, opt.label);
            const stats = el('span', 'shrink-0 text-[11px] font-semibold text-slate-600', `${opt.votes} (${opt.percent}%)`);
            content.appendChild(label);
            content.appendChild(stats);
            btn.appendChild(content);

            btn.addEventListener('click', async () => {
                clearError();
                try {
                    const res = await fetch(poll.vote_url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({ option_id: opt.id }),
                    });
                    const data = await res.json();
                    if (!res.ok) {
                        showError(data.message || 'Could not record your vote.');
                        return;
                    }
                    if (data.poll) {
                        renderPollContent(pollCard, data.poll);
                    }
                } catch {
                    showError('Network error while voting. Please try again.');
                }
            });

            optionsWrap.appendChild(btn);
        });

        pollCard.appendChild(optionsWrap);
    };

    const renderMessage = (msg) => {
        if (messageElements.has(msg.id)) {
            if (msg.poll && pollElements.has(msg.poll.id)) {
                renderPollContent(pollElements.get(msg.poll.id), msg.poll);
            }
            return;
        }

        const wrapper = el('div', `flex gap-2.5 ${msg.is_mine ? 'justify-end' : 'justify-start'}`);
        wrapper.dataset.messageId = String(msg.id);

        if (!msg.is_mine) {
            const avatar = el('span', 'mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-slate-700 text-[11px] font-bold text-white', msg.sender_initials);
            wrapper.appendChild(avatar);
        }

        const column = el('div', `max-w-[80%] sm:max-w-[70%] space-y-1 ${msg.is_mine ? 'items-end flex flex-col' : ''}`);

        const meta = el('div', `flex items-center gap-2 text-[11px] text-slate-500 ${msg.is_mine ? 'justify-end' : ''}`);
        meta.appendChild(el('span', 'font-semibold text-slate-700', msg.is_mine ? 'You' : msg.sender_name));
        meta.appendChild(el('span', '', msg.created_at_human));

        if (msg.can_delete) {
            const delBtn = el('button', 'text-rose-500 hover:text-rose-700 font-semibold cursor-pointer', 'Delete');
            delBtn.type = 'button';
            delBtn.addEventListener('click', async () => {
                if (!window.confirm('Delete this message?')) return;
                clearError();
                try {
                    const res = await fetch(msg.delete_url, {
                        method: 'DELETE',
                        headers: {
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                    });
                    if (!res.ok) {
                        showError('Could not delete this message.');
                        return;
                    }
                    wrapper.remove();
                    messageElements.delete(msg.id);
                    if (msg.poll) pollElements.delete(msg.poll.id);
                    updateEmptyState();
                } catch {
                    showError('Network error while deleting message.');
                }
            });
            meta.appendChild(delBtn);
        }
        column.appendChild(meta);

        if (msg.type === 'poll' && msg.poll) {
            const pollCard = el('div', 'w-72 sm:w-80 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs');
            renderPollContent(pollCard, msg.poll);
            pollElements.set(msg.poll.id, pollCard);
            column.appendChild(pollCard);
        } else {
            const bubbleClass = msg.is_mine
                ? 'rounded-2xl rounded-tr-sm bg-teal-600 text-white px-4 py-2.5 shadow-xs'
                : 'rounded-2xl rounded-tl-sm border border-slate-200 bg-white text-slate-900 px-4 py-2.5 shadow-xs';
            const bubble = el('div', bubbleClass);

            if (msg.body) {
                bubble.appendChild(el('p', 'whitespace-pre-wrap break-words text-sm leading-relaxed', msg.body));
            }

            if (msg.attachment) {
                const att = msg.attachment;
                const attWrap = el('div', msg.body ? 'mt-2.5' : '');

                if (att.is_image) {
                    const link = el('a', 'block overflow-hidden rounded-lg border border-black/10');
                    link.href = att.url;
                    link.target = '_blank';
                    link.rel = 'noopener';
                    const img = el('img', 'max-h-60 w-auto rounded-lg object-cover');
                    img.src = att.url;
                    img.alt = att.name || 'Image attachment';
                    link.appendChild(img);
                    attWrap.appendChild(link);
                } else if (att.is_video) {
                    const video = el('video', 'max-h-60 w-full rounded-lg bg-black');
                    video.src = att.url;
                    video.controls = true;
                    attWrap.appendChild(video);
                } else if (att.is_audio) {
                    const audio = el('audio', 'w-60');
                    audio.src = att.url;
                    audio.controls = true;
                    attWrap.appendChild(audio);
                }

                const fileLink = el(
                    'a',
                    `mt-1.5 inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold transition ${
                        msg.is_mine
                            ? 'bg-teal-700/70 text-white hover:bg-teal-700'
                            : 'bg-slate-100 text-slate-800 hover:bg-slate-200'
                    }`
                );
                fileLink.href = att.download_url;
                fileLink.appendChild(el('span', 'truncate max-w-[200px]', att.name || 'Download file'));
                if (att.size) {
                    fileLink.appendChild(el('span', 'opacity-75', `(${att.size})`));
                }
                attWrap.appendChild(fileLink);

                bubble.appendChild(attWrap);
            }

            column.appendChild(bubble);
        }

        wrapper.appendChild(column);
        messageList?.appendChild(wrapper);
        messageElements.set(msg.id, wrapper);
        if (msg.id > lastMessageId) {
            lastMessageId = msg.id;
        }
        updateEmptyState();
    };

    // Hydrate initial messages
    const initialJson = document.getElementById('messages-initial-data');
    if (initialJson) {
        try {
            const initialMessages = JSON.parse(initialJson.textContent || '[]');
            initialMessages.forEach(renderMessage);
            scrollToBottom();
        } catch {
            // Leave empty if JSON is malformed
        }
    }

    // File selection chip
    if (fileInput) {
        fileInput.addEventListener('change', () => {
            const file = fileInput.files?.[0];
            if (file && fileChip && fileChipName) {
                fileChipName.textContent = file.name;
                fileChip.classList.remove('hidden');
            } else if (fileChip) {
                fileChip.classList.add('hidden');
            }
        });
    }

    if (fileClearBtn && fileInput && fileChip) {
        fileClearBtn.addEventListener('click', () => {
            fileInput.value = '';
            fileChip.classList.add('hidden');
        });
    }

    // Send text / media message via AJAX
    if (composerForm) {
        composerForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            clearError();

            const hasText = (bodyInput?.value || '').trim().length > 0;
            const hasFile = Boolean(fileInput?.files?.length);
            if (!hasText && !hasFile) {
                showError('Please enter a message or attach a file.');
                return;
            }

            const formData = new FormData(composerForm);
            if (sendBtn) sendBtn.disabled = true;

            try {
                const res = await fetch(storeUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: formData,
                });
                const data = await res.json();
                if (!res.ok) {
                    const firstErr = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                    showError(firstErr || data.message || 'Could not send message.');
                    return;
                }

                if (data.message) {
                    renderMessage(data.message);
                    scrollToBottom();
                }

                if (bodyInput) bodyInput.value = '';
                if (fileInput) fileInput.value = '';
                if (fileChip) fileChip.classList.add('hidden');
            } catch {
                showError('Network error while sending message.');
            } finally {
                if (sendBtn) sendBtn.disabled = false;
            }
        });

        bodyInput?.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && !event.shiftKey) {
                event.preventDefault();
                composerForm.requestSubmit();
            }
        });
    }

    // Poll composer toggle & dynamic options
    if (pollToggleBtn && pollPanel) {
        pollToggleBtn.addEventListener('click', () => {
            pollPanel.classList.toggle('hidden');
            if (!pollPanel.classList.contains('hidden')) {
                pollQuestionInput?.focus();
            }
        });
    }

    if (pollCancelBtn && pollPanel) {
        pollCancelBtn.addEventListener('click', () => {
            pollPanel.classList.add('hidden');
        });
    }

    if (pollAddOptionBtn && pollOptionsContainer) {
        pollAddOptionBtn.addEventListener('click', () => {
            const count = pollOptionsContainer.querySelectorAll('input[name="options[]"]').length;
            if (count >= 8) return;

            const input = el(
                'input',
                'w-full rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 focus:border-teal-600 focus:outline-none'
            );
            input.type = 'text';
            input.name = 'options[]';
            input.maxLength = 160;
            input.placeholder = `Option ${count + 1}`;
            pollOptionsContainer.appendChild(input);
        });
    }

    if (pollForm) {
        pollForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            clearError();

            const question = (pollQuestionInput?.value || '').trim();
            const options = Array.from(pollForm.querySelectorAll('input[name="options[]"]'))
                .map((inp) => inp.value.trim())
                .filter(Boolean);

            if (!question) {
                showError('Please enter a poll question.');
                return;
            }
            if (options.length < 2) {
                showError('A poll needs at least 2 options.');
                return;
            }

            try {
                const res = await fetch(pollStoreUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({
                        recipient_id: dmRecipientId || null,
                        question,
                        options,
                    }),
                });
                const data = await res.json();
                if (!res.ok) {
                    const firstErr = data.errors ? Object.values(data.errors)[0]?.[0] : null;
                    showError(firstErr || data.message || 'Could not create poll.');
                    return;
                }

                if (data.message) {
                    renderMessage(data.message);
                    scrollToBottom();
                }

                pollForm.reset();
                pollPanel?.classList.add('hidden');
            } catch {
                showError('Network error while creating poll.');
            }
        });
    }

    // 3-second polling for new messages, deletions, and live poll vote tallies
    const pollFeed = async () => {
        if (document.hidden) return;
        const url = new URL(feedUrl, window.location.origin);
        url.searchParams.set('after_id', String(lastMessageId));
        if (dmRecipientId) {
            url.searchParams.set('dm', dmRecipientId);
        }

        try {
            const res = await fetch(url.toString(), {
                headers: { Accept: 'application/json' },
            });
            if (!res.ok) return;
            const data = await res.json();

            const nearBottom = scrollContainer
                ? scrollContainer.scrollHeight - scrollContainer.scrollTop - scrollContainer.clientHeight < 120
                : false;

            if (Array.isArray(data.messages) && data.messages.length > 0) {
                data.messages.forEach(renderMessage);
                if (nearBottom) scrollToBottom();
            }

            if (Array.isArray(data.polls)) {
                data.polls.forEach((poll) => {
                    const card = pollElements.get(poll.id);
                    if (card) renderPollContent(card, poll);
                });
            }

            if (Array.isArray(data.existing_ids)) {
                const liveSet = new Set(data.existing_ids.map(Number));
                for (const [id, node] of messageElements.entries()) {
                    if (!liveSet.has(Number(id))) {
                        node.remove();
                        messageElements.delete(id);
                    }
                }
                updateEmptyState();
            }
        } catch {
            // Silently retry on next tick
        }
    };

    window.setInterval(pollFeed, 3000);
}

document.addEventListener('DOMContentLoaded', initMessagesApp);
