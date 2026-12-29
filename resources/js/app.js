import './bootstrap';
import './messages';
import './meetings';

document.addEventListener('DOMContentLoaded', () => {
    const closeAllDropdowns = (except = null) => {
        document.querySelectorAll('[data-dropdown-menu]').forEach((menu) => {
            if (menu !== except) {
                menu.classList.add('hidden');
            }
        });
        document.querySelectorAll('[data-dropdown-toggle]').forEach((btn) => {
            const targetId = btn.getAttribute('data-dropdown-toggle');
            const targetMenu = targetId ? document.getElementById(targetId) : null;
            if (targetMenu !== except) {
                btn.setAttribute('aria-expanded', 'false');
            }
        });
    };

    document.querySelectorAll('[data-dropdown-toggle]').forEach((toggle) => {
        toggle.addEventListener('click', (event) => {
            event.stopPropagation();
            const targetId = toggle.getAttribute('data-dropdown-toggle');
            const menu = targetId ? document.getElementById(targetId) : null;
            if (!menu) return;

            const isHidden = menu.classList.contains('hidden');
            closeAllDropdowns(menu);
            menu.classList.toggle('hidden', !isHidden);
            toggle.setAttribute('aria-expanded', String(isHidden));
        });
    });

    document.querySelectorAll('[data-dropdown-menu]').forEach((menu) => {
        menu.addEventListener('click', (event) => {
            if (event.target.closest('[data-coming-soon]')) {
                closeAllDropdowns();
                return;
            }
            event.stopPropagation();
        });
    });

    document.addEventListener('click', () => closeAllDropdowns());

    // Coming-soon placeholder modal
    const modal = document.getElementById('feature-placeholder-modal');
    const modalTitle = document.getElementById('feature-modal-title');
    const modalDesc = document.getElementById('feature-modal-description');
    const modalBackLabel = document.getElementById('feature-modal-back-label');

    const closeModal = () => {
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.body.classList.remove('overflow-hidden');
    };

    const openModal = (title, description, backLabel) => {
        if (!modal || !modalTitle || !modalDesc) return;
        modalTitle.textContent = title;
        modalDesc.textContent = description;
        if (modalBackLabel) {
            modalBackLabel.textContent = backLabel || 'Back';
        }
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.classList.add('overflow-hidden');
    };

    document.querySelectorAll('[data-coming-soon]').forEach((trigger) => {
        trigger.addEventListener('click', (event) => {
            event.preventDefault();
            closeAllDropdowns();
            const title = trigger.getAttribute('data-coming-soon') || 'Feature';
            const description =
                trigger.getAttribute('data-coming-soon-desc') ||
                'This section is planned and will be implemented incrementally in the next step.';
            const backLabel = trigger.getAttribute('data-coming-soon-back') || 'Back';
            openModal(title, description, backLabel);
        });
    });

    if (modal) {
        modal.querySelectorAll('[data-modal-close]').forEach((btn) => {
            btn.addEventListener('click', closeModal);
        });

        modal.addEventListener('click', (event) => {
            if (event.target === modal) {
                closeModal();
            }
        });
    }

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeAllDropdowns();
            closeModal();
        }
    });

    // Copy-to-clipboard buttons for invite links
    document.querySelectorAll('[data-copy-target]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const targetId = btn.getAttribute('data-copy-target');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) return;

            const originalText = btn.textContent;
            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(input.value);
                } else {
                    input.select();
                    document.execCommand('copy');
                }
                btn.textContent = 'Copied!';
                setTimeout(() => {
                    btn.textContent = originalText;
                }, 1800);
            } catch {
                input.select();
            }
        });
    });

    // Print / Save as PDF buttons
    document.querySelectorAll('[data-print-trigger]').forEach((btn) => {
        btn.addEventListener('click', () => {
            window.print();
        });
    });

    // Auto-submit select filters (e.g., contribution project dropdown)
    document.querySelectorAll('[data-auto-submit]').forEach((el) => {
        el.addEventListener('change', () => {
            el.form?.submit();
        });
    });

    // Live preview for profile picture picker
    document.querySelectorAll('[data-avatar-input]').forEach((input) => {
        input.addEventListener('change', () => {
            const file = input.files && input.files[0];
            if (!file) return;

            const previewId = input.getAttribute('data-avatar-preview');
            const initialsId = input.getAttribute('data-avatar-initials');
            const filenameId = input.getAttribute('data-avatar-filename');

            const preview = previewId ? document.getElementById(previewId) : null;
            const initials = initialsId ? document.getElementById(initialsId) : null;
            const filename = filenameId ? document.getElementById(filenameId) : null;

            if (filename) {
                filename.textContent = `Selected: ${file.name} — click Save Changes to upload.`;
            }

            if (preview && file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = (e) => {
                    if (typeof e.target?.result === 'string') {
                        preview.src = e.target.result;
                        preview.classList.remove('hidden');
                        initials?.classList.add('hidden');
                    }
                };
                reader.readAsDataURL(file);
            }
        });
    });

    // Client-side filter for Company-Wide Project Health table
    const teamFilter = document.getElementById('analytics-team-filter');
    const healthFilter = document.getElementById('analytics-health-filter');
    const projectRows = document.querySelectorAll('[data-project-health-row]');

    if (projectRows.length > 0 && (teamFilter || healthFilter)) {
        const applyFilters = () => {
            const selectedTeam = teamFilter ? teamFilter.value : 'all';
            const selectedHealth = healthFilter ? healthFilter.value : 'all';
            let visibleCount = 0;

            projectRows.forEach((row) => {
                const rowTeam = row.getAttribute('data-team-id') || '';
                const rowHealth = row.getAttribute('data-health') || '';
                const matchTeam = selectedTeam === 'all' || rowTeam === selectedTeam;
                const matchHealth = selectedHealth === 'all' || rowHealth === selectedHealth;
                const show = matchTeam && matchHealth;

                row.classList.toggle('hidden', !show);
                if (show) visibleCount += 1;
            });

            const emptyRow = document.getElementById('analytics-project-empty-row');
            if (emptyRow) {
                emptyRow.classList.toggle('hidden', visibleCount > 0);
            }
        };

        teamFilter?.addEventListener('change', applyFilters);
        healthFilter?.addEventListener('change', applyFilters);
    }
});
