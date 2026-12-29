function initMeetingRoom() {
    const app = document.getElementById('meeting-room-app');
    if (!app) return;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const isOngoing = app.dataset.isOngoing === '1';
    const displayName = app.dataset.displayName || 'Participant';
    const userInitials = app.dataset.userInitials || 'U';
    const notesUrl = app.dataset.notesUrl || '';
    const joinUrl = app.dataset.webrtcJoinUrl || '';
    const signalUrl = app.dataset.webrtcSignalUrl || '';
    const pollUrl = app.dataset.webrtcPollUrl || '';
    const leaveUrl = app.dataset.webrtcLeaveUrl || '';
    const meetingsIndexUrl = app.dataset.meetingsIndexUrl || '';

    const container = document.getElementById('webrtc-audio-container');
    const participantsGrid = document.getElementById('webrtc-participants-grid');
    const remoteAudioHost = document.getElementById('webrtc-remote-audio');
    const callStatusText = document.getElementById('call-status-text');
    const muteBtn = document.getElementById('call-mute-btn');
    const muteBtnLabel = document.getElementById('call-mute-label');
    const endForm = document.getElementById('call-end-form');
    const endBtn = document.getElementById('call-end-btn');
    const endNotesHidden = document.getElementById('call-end-notes-input');

    const notesTextarea = document.getElementById('meeting-notes-textarea');
    const saveNotesBtn = document.getElementById('save-notes-btn');
    const notesStatus = document.getElementById('notes-save-status');

    // Generate unique peer ID for this browser tab
    const generatePeerId = () => {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return 'p-' + window.crypto.randomUUID().replace(/-/g, '').slice(0, 20);
        }
        return 'p-' + Math.random().toString(36).slice(2, 12) + Date.now().toString(36);
    };

    const myPeerId = generatePeerId();
    const rtcConfig = {
        iceServers: [
            { urls: 'stun:stun.l.google.com:19302' },
            { urls: 'stun:stun1.l.google.com:19302' },
        ],
    };

    let localStream = null;
    let isMuted = false;
    let isLocalSpeaking = false;
    let pollTimer = null;
    let isPolling = false;
    let hasLeft = false;
    let lastSignalId = 0;

    // peerId -> { pc, audioEl, pendingCandidates, makingOffer, state }
    const peers = new Map();
    let latestParticipants = [];

    const setMuteUi = (muted) => {
        isMuted = muted;
        if (localStream) {
            localStream.getAudioTracks().forEach((track) => {
                track.enabled = !muted;
            });
        }
        if (muteBtn && muteBtnLabel) {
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
        }
        renderParticipants(latestParticipants);
    };

    const setCallStatus = (text) => {
        if (callStatusText) {
            callStatusText.textContent = text;
        }
    };

    const postJson = async (url, body) => {
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify(body),
        });
        const data = await res.json().catch(() => ({}));
        return { ok: res.ok, status: res.status, data };
    };

    const sendSignal = async (toPeerId, type, payload) => {
        if (!signalUrl || hasLeft) return;
        try {
            await postJson(signalUrl, {
                from_peer_id: myPeerId,
                to_peer_id: toPeerId,
                type,
                payload,
            });
        } catch {
            // Transient signaling failure; next poll keeps peer synced
        }
    };

    const renderParticipants = (participants) => {
        if (!participantsGrid) return;
        latestParticipants = participants;

        participantsGrid.innerHTML = '';

        const list = participants.length > 0
            ? participants
            : [{ peer_id: myPeerId, name: displayName, initials: userInitials, is_muted: isMuted }];

        list.forEach((p) => {
            const isSelf = p.peer_id === myPeerId;
            const muted = isSelf ? isMuted : Boolean(p.is_muted);
            const peerEntry = peers.get(p.peer_id);
            const connState = isSelf
                ? (localStream ? 'In call (You)' : 'Mic unavailable (You)')
                : (peerEntry?.state || 'Connecting...');

            const speakingRing = isSelf && isLocalSpeaking && !muted
                ? 'ring-4 ring-emerald-400/70'
                : 'ring-2 ring-slate-700';

            const card = document.createElement('div');
            card.className = 'flex flex-col items-center justify-center rounded-xl border border-slate-700/80 bg-slate-800/80 px-5 py-6 text-center transition';

            const avatar = document.createElement('div');
            avatar.className = `flex h-16 w-16 items-center justify-center rounded-full text-lg font-bold text-white transition-all ${
                isSelf ? 'bg-teal-600' : 'bg-indigo-600'
            } ${speakingRing}`;
            avatar.textContent = p.initials || 'U';

            const nameEl = document.createElement('p');
            nameEl.className = 'mt-3 max-w-full truncate text-sm font-bold text-white';
            nameEl.textContent = p.name + (isSelf ? ' (You)' : '');

            const statusRow = document.createElement('div');
            statusRow.className = 'mt-1.5 inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold';
            if (muted) {
                statusRow.classList.add('bg-amber-500/20', 'text-amber-300');
                statusRow.textContent = 'Muted';
            } else if (connState === 'Connected' || connState === 'In call (You)') {
                statusRow.classList.add('bg-emerald-500/20', 'text-emerald-300');
                statusRow.textContent = connState;
            } else {
                statusRow.classList.add('bg-slate-700', 'text-slate-300');
                statusRow.textContent = connState;
            }

            card.appendChild(avatar);
            card.appendChild(nameEl);
            card.appendChild(statusRow);
            participantsGrid.appendChild(card);
        });
    };

    const monitorLocalMicLevel = (stream) => {
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();
            const analyser = ctx.createAnalyser();
            analyser.fftSize = 256;
            const source = ctx.createMediaStreamSource(stream);
            source.connect(analyser);
            const data = new Uint8Array(analyser.frequencyBinCount);

            const tick = () => {
                if (hasLeft) {
                    ctx.close().catch(() => {});
                    return;
                }
                analyser.getByteFrequencyData(data);
                const avg = data.reduce((sum, v) => sum + v, 0) / data.length;
                const speaking = !isMuted && avg > 18;
                if (speaking !== isLocalSpeaking) {
                    isLocalSpeaking = speaking;
                    renderParticipants(latestParticipants);
                }
                requestAnimationFrame(tick);
            };
            requestAnimationFrame(tick);
        } catch {
            // Optional visual indicator only
        }
    };

    const createPeerConnection = (remotePeerId) => {
        if (peers.has(remotePeerId)) {
            return peers.get(remotePeerId);
        }

        const pc = new RTCPeerConnection(rtcConfig);
        const audioEl = document.createElement('audio');
        audioEl.autoplay = true;
        audioEl.playsInline = true;
        audioEl.dataset.peerId = remotePeerId;
        remoteAudioHost?.appendChild(audioEl);

        const entry = {
            pc,
            audioEl,
            pendingCandidates: [],
            state: 'Connecting...',
        };
        peers.set(remotePeerId, entry);

        if (localStream) {
            localStream.getTracks().forEach((track) => {
                pc.addTrack(track, localStream);
            });
        } else {
            // Still allow receiving remote audio if local mic is unavailable
            pc.addTransceiver('audio', { direction: 'recvonly' });
        }

        pc.ontrack = (event) => {
            if (event.streams && event.streams[0]) {
                audioEl.srcObject = event.streams[0];
                audioEl.play().catch(() => {});
            }
        };

        pc.onicecandidate = (event) => {
            if (event.candidate) {
                sendSignal(remotePeerId, 'ice', event.candidate.toJSON());
            }
        };

        pc.onconnectionstatechange = () => {
            const st = pc.connectionState;
            if (st === 'connected') {
                entry.state = 'Connected';
            } else if (st === 'failed' || st === 'disconnected') {
                entry.state = 'Reconnecting...';
            } else if (st === 'closed') {
                entry.state = 'Disconnected';
            } else {
                entry.state = 'Connecting...';
            }
            renderParticipants(latestParticipants);
        };

        return entry;
    };

    const closePeer = (remotePeerId) => {
        const entry = peers.get(remotePeerId);
        if (!entry) return;
        try {
            entry.pc.close();
        } catch {
            // Ignore close errors
        }
        entry.audioEl.remove();
        peers.delete(remotePeerId);
    };

    const drainIceCandidates = async (entry) => {
        while (entry.pendingCandidates.length > 0) {
            const cand = entry.pendingCandidates.shift();
            try {
                await entry.pc.addIceCandidate(new RTCIceCandidate(cand));
            } catch {
                // Ignore stale ICE candidate
            }
        }
    };

    const handleSignal = async (signal) => {
        const fromId = signal.from_peer_id;
        if (!fromId || fromId === myPeerId) return;

        const entry = createPeerConnection(fromId);
        const pc = entry.pc;

        try {
            if (signal.type === 'offer') {
                await pc.setRemoteDescription(new RTCSessionDescription(signal.payload));
                await drainIceCandidates(entry);
                const answer = await pc.createAnswer();
                await pc.setLocalDescription(answer);
                await sendSignal(fromId, 'answer', pc.localDescription.toJSON());
            } else if (signal.type === 'answer') {
                if (pc.signalingState === 'have-local-offer') {
                    await pc.setRemoteDescription(new RTCSessionDescription(signal.payload));
                    await drainIceCandidates(entry);
                }
            } else if (signal.type === 'ice') {
                if (pc.remoteDescription && pc.remoteDescription.type) {
                    await pc.addIceCandidate(new RTCIceCandidate(signal.payload));
                } else {
                    entry.pendingCandidates.push(signal.payload);
                }
            }
        } catch {
            // Avoid interrupting call loop on single malformed signal
        }
    };

    const syncParticipants = async (participants) => {
        const activeIds = new Set(participants.map((p) => p.peer_id));

        // Clean up departed peers
        for (const existingPeerId of Array.from(peers.keys())) {
            if (!activeIds.has(existingPeerId)) {
                closePeer(existingPeerId);
            }
        }

        // Connect to new peers (glare-free: lexicographically larger peer_id initiates offer)
        for (const p of participants) {
            if (p.peer_id === myPeerId) continue;
            if (!peers.has(p.peer_id)) {
                const entry = createPeerConnection(p.peer_id);
                if (myPeerId > p.peer_id) {
                    try {
                        const offer = await entry.pc.createOffer();
                        await entry.pc.setLocalDescription(offer);
                        await sendSignal(p.peer_id, 'offer', entry.pc.localDescription.toJSON());
                    } catch {
                        // Will retry if peer reconnects
                    }
                }
            }
        }

        renderParticipants(participants);
    };

    const pollRoom = async () => {
        if (hasLeft || isPolling || !pollUrl) return;
        isPolling = true;
        try {
            const url = `${pollUrl}?peer_id=${encodeURIComponent(myPeerId)}&after_signal_id=${lastSignalId}&is_muted=${isMuted ? '1' : '0'}`;
            const res = await fetch(url, {
                headers: { Accept: 'application/json' },
            });
            if (!res.ok) return;
            const data = await res.json();

            if (data.status && data.status !== 'ongoing') {
                cleanupCall(false);
                if (meetingsIndexUrl) {
                    window.location.href = meetingsIndexUrl;
                }
                return;
            }

            if (Array.isArray(data.participants)) {
                await syncParticipants(data.participants);
            }

            if (Array.isArray(data.signals) && data.signals.length > 0) {
                for (const sig of data.signals) {
                    await handleSignal(sig);
                }
            }

            if (typeof data.last_signal_id === 'number') {
                lastSignalId = Math.max(lastSignalId, data.last_signal_id);
            }
        } catch {
            // Keep polling through temporary network hiccups
        } finally {
            isPolling = false;
        }
    };

    const cleanupCall = (notifyServer = true) => {
        if (hasLeft) return;
        hasLeft = true;

        if (pollTimer) {
            clearInterval(pollTimer);
            pollTimer = null;
        }

        for (const peerId of Array.from(peers.keys())) {
            closePeer(peerId);
        }

        if (localStream) {
            localStream.getTracks().forEach((track) => track.stop());
            localStream = null;
        }

        if (notifyServer && leaveUrl) {
            const payload = new FormData();
            payload.append('_token', csrfToken);
            payload.append('peer_id', myPeerId);
            if (navigator.sendBeacon) {
                navigator.sendBeacon(leaveUrl, payload);
            } else {
                fetch(leaveUrl, { method: 'POST', body: payload, keepalive: true }).catch(() => {});
            }
        }
    };

    const startWebRtcCall = async () => {
        if (!container || !joinUrl) return;

        renderParticipants([]);

        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            setCallStatus('Browser microphone API requires HTTPS or http://127.0.0.1. You can still listen and take notes.');
        } else {
            try {
                localStream = await navigator.mediaDevices.getUserMedia({
                    audio: {
                        echoCancellation: true,
                        noiseSuppression: true,
                        autoGainControl: true,
                    },
                    video: false,
                });
                monitorLocalMicLevel(localStream);
                setCallStatus('');
            } catch {
                setCallStatus('Microphone permission denied or no mic found — joined in listen-only mode.');
            }
        }

        try {
            const { ok, data } = await postJson(joinUrl, {
                peer_id: myPeerId,
                is_muted: isMuted,
            });
            if (!ok) {
                setCallStatus(data.message || 'Could not join the audio call.');
                return;
            }
            if (typeof data.last_signal_id === 'number') {
                lastSignalId = data.last_signal_id;
            }
            if (Array.isArray(data.participants)) {
                await syncParticipants(data.participants);
            }
        } catch {
            setCallStatus('Could not connect to call signaling server.');
            return;
        }

        pollTimer = setInterval(pollRoom, 1500);
        window.addEventListener('pagehide', () => cleanupCall(true));
        window.addEventListener('beforeunload', () => cleanupCall(true));
    };

    if (isOngoing) {
        startWebRtcCall();
    }

    muteBtn?.addEventListener('click', () => {
        setMuteUi(!isMuted);
        pollRoom();
    });

    if (endForm && endBtn) {
        endForm.addEventListener('submit', () => {
            if (endNotesHidden && notesTextarea) {
                endNotesHidden.value = notesTextarea.value;
            }
            cleanupCall(false);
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
