function initMeetingRoom() {
    const app = document.getElementById('meeting-room-app');
    if (!app) return;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const isOngoing = app.dataset.isOngoing === '1';
    const domain = app.dataset.jitsiDomain || 'meet.jit.si';
    const roomName = app.dataset.roomName || '';
    const displayName = app.dataset.displayName || 'Participant';
    const notesUrl = app.dataset.notesUrl || '';

    const container = document.getElementById('jitsi-audio-container');
    const callStatusText = document.getElementById('call-status-text');
    const muteBtn = document.getElementById('call-mute-btn');
    const muteBtnLabel = document.getElementById('call-mute-label');
    const endForm = document.getElementById('call-end-form');
    const endBtn = document.getElementById('call-end-btn');
    const endNotesHidden = document.getElementById('call-end-notes-input');

    const notesTextarea = document.getElementById('meeting-notes-textarea');
    const saveNotesBtn = document.getElementById('save-notes-btn');
    const notesStatus = document.getElementById('notes-save-status');

    let api = null;
    let isMuted = false;

    const setMuteUi = (muted) => {
        isMuted = muted;
        if (!muteBtn || !muteBtnLabel) return;
        muteBtn.setAttribute('aria-pressed', String(muted));
        if (muted) {
            muteBtnLabel.textContent = 'Unmute Mic';
            muteBtn.classList.remove('bg-slate-800', 'hover:bg-slate-700');
            muteBtn.classList.add('bg-amber-600', 'hover:bg-amber-500');
        } else {
            muteBtnLabel.textContent = 'Mute Mic';
            muteBtn.classList.remove('bg-amber-600', 'hover:bg-amber-500');
            muteBtn.classList.add('bg-slate-800', 'hover:bg-slate-700');
        }
    };

    const setCallStatus = (text) => {
        if (callStatusText) {
            callStatusText.textContent = text;
        }
    };

    const mountJitsiAudio = () => {
        if (!container || !roomName) return;

        const initApi = () => {
            try {
                container.innerHTML = '';
                api = new window.JitsiMeetExternalAPI(domain, {
                    roomName,
                    parentNode: container,
                    width: '100%',
                    height: 300,
                    userInfo: { displayName },
                    configOverwrite: {
                        startAudioOnly: true,
                        startWithVideoMuted: true,
                        startWithAudioMuted: false,
                        prejoinPageEnabled: false,
                        disableDeepLinking: true,
                        toolbarButtons: [],
                    },
                    interfaceConfigOverwrite: {
                        TOOLBAR_BUTTONS: [],
                        SHOW_JITSI_WATERMARK: false,
                        SHOW_WATERMARK_FOR_GUESTS: false,
                    },
                });

                setCallStatus('Connected to audio room (video disabled).');

                api.addEventListener('audioMuteStatusChanged', (event) => {
                    setMuteUi(Boolean(event?.muted));
                });

                api.addEventListener('readyToClose', () => {
                    if (endForm) {
                        if (endNotesHidden && notesTextarea) {
                            endNotesHidden.value = notesTextarea.value;
                        }
                        endForm.submit();
                    }
                });
            } catch {
                setCallStatus('Audio widget could not initialize. You can still take meeting notes or retry.');
            }
        };

        if (window.JitsiMeetExternalAPI) {
            initApi();
            return;
        }

        const script = document.createElement('script');
        script.src = `https://${domain}/external_api.js`;
        script.async = true;
        script.onload = initApi;
        script.onerror = () => {
            setCallStatus(`Could not reach ${domain}. Check your internet connection — meeting notes still work offline.`);
        };
        document.head.appendChild(script);
    };

    if (isOngoing) {
        mountJitsiAudio();
    }

    muteBtn?.addEventListener('click', () => {
        if (api) {
            api.executeCommand('toggleAudio');
        } else {
            setMuteUi(!isMuted);
        }
    });

    if (endForm && endBtn) {
        endForm.addEventListener('submit', () => {
            if (endNotesHidden && notesTextarea) {
                endNotesHidden.value = notesTextarea.value;
            }
            if (api) {
                try {
                    api.executeCommand('hangup');
                    api.dispose();
                } catch {
                    // Proceed ending call server-side
                }
            }
            endBtn.disabled = true;
        });
    }

    // Save meeting notes via AJAX without dropping the active call
    const saveNotes = async () => {
        if (!notesUrl || !notesTextarea || !saveNotesBtn) return;

        saveNotesBtn.disabled = true;
        if (notesStatus) notesStatus.textContent = 'Saving...';

        try {
            const res = await fetch(notesUrl, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ notes: notesTextarea.value }),
            });
            const data = await res.json();
            if (!res.ok) {
                if (notesStatus) notesStatus.textContent = data.message || 'Could not save notes.';
                return;
            }
            if (notesStatus) {
                notesStatus.textContent = `Saved ${data.updated_at} by ${data.updated_by}`;
            }
        } catch {
            if (notesStatus) notesStatus.textContent = 'Network error while saving notes.';
        } finally {
            saveNotesBtn.disabled = false;
        }
    };

    saveNotesBtn?.addEventListener('click', saveNotes);

    notesTextarea?.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
            saveNotes();
        }
    });
}

document.addEventListener('DOMContentLoaded', initMeetingRoom);
