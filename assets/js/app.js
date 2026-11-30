/**
 * DeskShare — app.js
 * Client-side interactivity for booking modal, cancellation, and API interactions.
 */

/**
 * Read the CSRF token from the meta tag in <head>.
 */
function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
}

/**
 * Booking Modal Controller
 */
function initBookingModal() {
    const modal = document.getElementById('bookingModal');
    if (!modal) return;

    const modalTitle = document.getElementById('modalTitle');
    const modalSpaceName = document.getElementById('modalSpaceName');
    const modalBackdrop = document.getElementById('modalBackdrop');
    const modalCloseBtn = document.getElementById('modalCloseBtn');
    const cancelModalBtn = document.getElementById('cancelModalBtn');
    const confirmBookingBtn = document.getElementById('confirmBookingBtn');
    const bookingDateInput = document.getElementById('bookingDate');
    const slotsContainer = document.getElementById('slotsContainer');
    const bookingMessage = document.getElementById('bookingMessage');

    let currentSpaceId = null;
    let selectedSlotId = null;

    function openModal(spaceId, spaceName) {
        currentSpaceId = spaceId;
        selectedSlotId = null;
        if (modalSpaceName) modalSpaceName.textContent = spaceName;
        if (modalTitle) modalTitle.textContent = 'Book ' + spaceName;

        // Reset fields
        if (bookingDateInput) {
            if (!bookingDateInput.value) {
                const today = new Date().toISOString().split('T')[0];
                bookingDateInput.value = today;
            }
        }
        if (bookingMessage) {
            bookingMessage.className = 'hidden';
            bookingMessage.innerHTML = '';
        }
        if (confirmBookingBtn) {
            confirmBookingBtn.disabled = true;
            confirmBookingBtn.innerHTML = 'Confirm Booking';
        }

        modal.classList.remove('hidden');
        modal.classList.add('flex');

        if (bookingDateInput && bookingDateInput.value) {
            fetchAvailability(currentSpaceId, bookingDateInput.value);
        } else {
            renderPromptMessage('Pick a date to see available slots');
        }

        if (window.lucide) window.lucide.createIcons();
    }

    function closeModal() {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        currentSpaceId = null;
        selectedSlotId = null;
        if (bookingMessage) {
            bookingMessage.className = 'hidden';
            bookingMessage.innerHTML = '';
        }
    }

    function renderPromptMessage(msg) {
        if (!slotsContainer) return;
        slotsContainer.className = 'min-h-[80px] flex items-center justify-center rounded-lg border border-dashed border-slate-200 bg-slate-50';
        slotsContainer.innerHTML = `<p class="text-sm text-slate-400 py-4">${msg}</p>`;
    }

    function renderSpinner() {
        if (!slotsContainer) return;
        slotsContainer.className = 'min-h-[80px] flex items-center justify-center rounded-lg border border-slate-100 bg-slate-50';
        slotsContainer.innerHTML = `
            <div class="flex items-center gap-2 py-4 text-teal-700 text-sm">
                <span class="spinner spinner-teal"></span>
                <span>Checking available slots…</span>
            </div>
        `;
    }

    async function fetchAvailability(spaceId, date) {
        if (!spaceId || !date) return;
        renderSpinner();
        selectedSlotId = null;
        if (confirmBookingBtn) confirmBookingBtn.disabled = true;

        try {
            // Determine api path based on current path
            const apiPath = window.location.pathname.includes('/admin/') ? '../api/availability.php' : 'api/availability.php';
            const resp = await fetch(`${apiPath}?space_id=${encodeURIComponent(spaceId)}&date=${encodeURIComponent(date)}`, {
                headers: { 'Accept': 'application/json' }
            });
            const data = await resp.json();

            if (!resp.ok || !data.ok) {
                const errMsg = data.error || 'Failed to check slot availability.';
                slotsContainer.className = 'p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-600';
                slotsContainer.textContent = errMsg;
                return;
            }

            const slots = data.slots || [];
            if (slots.length === 0) {
                renderPromptMessage('No time slots configured.');
                return;
            }

            slotsContainer.className = 'grid grid-cols-2 gap-2 max-h-48 overflow-y-auto p-1';
            slotsContainer.innerHTML = '';

            slots.forEach(slot => {
                const startTime = slot.start_time.substring(0, 5);
                const endTime = slot.end_time.substring(0, 5);
                const timeText = `${startTime} – ${endTime}`;

                const btn = document.createElement('button');
                btn.type = 'button';

                if (slot.available) {
                    btn.className = 'slot-btn p-2.5 rounded-lg border-2 border-teal-600 text-teal-800 text-xs font-semibold hover:bg-teal-50 transition-colors flex flex-col items-center justify-center';
                    btn.innerHTML = `<span>${timeText}</span><span class="text-[10px] text-teal-600 font-normal">Available</span>`;
                    btn.addEventListener('click', () => {
                        // Deselect other slots
                        slotsContainer.querySelectorAll('.slot-btn').forEach(b => {
                            b.className = 'slot-btn p-2.5 rounded-lg border-2 border-teal-600 text-teal-800 text-xs font-semibold hover:bg-teal-50 transition-colors flex flex-col items-center justify-center';
                            const subSpan = b.querySelector('span:last-child');
                            if (subSpan) {
                                subSpan.className = 'text-[10px] text-teal-600 font-normal';
                                subSpan.textContent = 'Available';
                            }
                        });

                        // Select this slot
                        selectedSlotId = slot.id;
                        btn.className = 'slot-btn p-2.5 rounded-lg bg-teal-700 text-white border-2 border-teal-700 text-xs font-semibold transition-colors flex flex-col items-center justify-center shadow-sm';
                        const subSpan = btn.querySelector('span:last-child');
                        if (subSpan) {
                            subSpan.className = 'text-[10px] text-teal-100 font-medium';
                            subSpan.textContent = 'Selected';
                        }

                        if (confirmBookingBtn) confirmBookingBtn.disabled = false;
                    });
                } else {
                    btn.disabled = true;
                    btn.className = 'p-2.5 rounded-lg bg-slate-100 border border-slate-200 text-slate-400 text-xs flex flex-col items-center justify-center cursor-not-allowed opacity-60';
                    btn.innerHTML = `<span>${timeText}</span><span class="text-[10px] text-slate-400 font-normal">Taken</span>`;
                }

                slotsContainer.appendChild(btn);
            });

        } catch (err) {
            slotsContainer.className = 'p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-600';
            slotsContainer.textContent = 'Network error while checking slot availability.';
        }
    }

    async function confirmBooking(spaceId, slotId, date) {
        if (!spaceId || !slotId || !date) return;

        if (confirmBookingBtn) {
            confirmBookingBtn.disabled = true;
            confirmBookingBtn.innerHTML = '<span class="spinner mr-2"></span>Booking…';
        }

        if (bookingMessage) {
            bookingMessage.className = 'hidden';
            bookingMessage.innerHTML = '';
        }

        try {
            const apiPath = window.location.pathname.includes('/admin/') ? '../api/book_space.php' : 'api/book_space.php';
            const resp = await fetch(apiPath, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': getCsrfToken()
                },
                body: JSON.stringify({
                    space_id: spaceId,
                    slot_id: slotId,
                    booking_date: date
                })
            });

            const data = await resp.json();

            if (resp.ok && data.ok) {
                bookingMessage.className = 'p-3 bg-green-50 border border-green-200 text-green-700 text-sm rounded-lg flex items-center gap-2';
                bookingMessage.innerHTML = '<i data-lucide="check-circle" class="w-4 h-4 text-green-600"></i> Booking submitted! Awaiting admin approval.';
                if (window.lucide) window.lucide.createIcons();

                setTimeout(() => {
                    closeModal();
                    if (window.location.pathname.includes('dashboard.php')) {
                        window.location.reload();
                    }
                }, 2000);
            } else {
                const errMsg = data.error || 'Failed to book space.';
                bookingMessage.className = 'p-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg flex items-center gap-2';
                bookingMessage.innerHTML = `<i data-lucide="alert-circle" class="w-4 h-4 text-red-600"></i> ${errMsg}`;
                if (window.lucide) window.lucide.createIcons();

                if (confirmBookingBtn) {
                    confirmBookingBtn.disabled = false;
                    confirmBookingBtn.innerHTML = 'Confirm Booking';
                }
            }
        } catch (err) {
            bookingMessage.className = 'p-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg flex items-center gap-2';
            bookingMessage.innerHTML = '<i data-lucide="alert-circle" class="w-4 h-4 text-red-600"></i> Network error. Please try again.';
            if (window.lucide) window.lucide.createIcons();

            if (confirmBookingBtn) {
                confirmBookingBtn.disabled = false;
                confirmBookingBtn.innerHTML = 'Confirm Booking';
            }
        }
    }

    // Attach click listeners to "Book Now" buttons
    document.querySelectorAll('.book-now-btn').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const spaceId = parseInt(btn.getAttribute('data-space-id'), 10);
            const spaceName = btn.getAttribute('data-space-name') || 'Study Space';
            openModal(spaceId, spaceName);
        });
    });

    // Date change listener
    if (bookingDateInput) {
        bookingDateInput.addEventListener('change', () => {
            if (currentSpaceId && bookingDateInput.value) {
                fetchAvailability(currentSpaceId, bookingDateInput.value);
            }
        });
    }

    // Close buttons & backdrop
    if (modalCloseBtn) modalCloseBtn.addEventListener('click', closeModal);
    if (cancelModalBtn) cancelModalBtn.addEventListener('click', closeModal);
    if (modalBackdrop) modalBackdrop.addEventListener('click', closeModal);

    // Confirm booking click
    if (confirmBookingBtn) {
        confirmBookingBtn.addEventListener('click', () => {
            if (currentSpaceId && selectedSlotId && bookingDateInput && bookingDateInput.value) {
                confirmBooking(currentSpaceId, selectedSlotId, bookingDateInput.value);
            }
        });
    }

    // Escape key to close
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
            closeModal();
        }
    });
}

/**
 * Student Dashboard — Cancel Booking
 */
function initCancelButtons() {
    const cancelButtons = document.querySelectorAll('.cancel-reservation-btn');
    if (!cancelButtons.length) return;

    cancelButtons.forEach(btn => {
        btn.addEventListener('click', async (e) => {
            e.preventDefault();
            const reservationId = parseInt(btn.getAttribute('data-reservation-id'), 10);
            if (!reservationId) return;

            const confirmed = window.confirm('Are you sure you want to cancel this booking?');
            if (!confirmed) return;

            const originalText = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner spinner-teal"></span>';

            try {
                const apiPath = window.location.pathname.includes('/admin/') ? '../api/cancel_booking.php' : 'api/cancel_booking.php';
                const resp = await fetch(apiPath, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': getCsrfToken()
                    },
                    body: JSON.stringify({ reservation_id: reservationId })
                });

                const data = await resp.json();

                if (resp.ok && data.ok) {
                    const row = btn.closest('tr');
                    if (row) {
                        row.classList.add('transition-all', 'duration-300', 'opacity-0');
                        setTimeout(() => {
                            row.remove();
                            const tbody = document.querySelector('#reservationsTable tbody');
                            if (tbody && tbody.children.length === 0) {
                                window.location.reload();
                            }
                        }, 300);
                    } else {
                        window.location.reload();
                    }
                } else {
                    alert(data.error || 'Failed to cancel reservation.');
                    btn.disabled = false;
                    btn.innerHTML = originalText;
                }
            } catch (err) {
                alert('Network error while cancelling reservation.');
                btn.disabled = false;
                btn.innerHTML = originalText;
            }
        });
    });
}

// Initialise everything when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    initBookingModal();
    initCancelButtons();
});


/* ── Campus AI Assistant ─────────────────────────────────────────── */
function initCampusAssistant() {
    var baseUrl = window.DESKSHARE_BASE_URL || '';
    var apiUrl  = baseUrl + '/api/assistant_chat.php';

    var pageContainer = document.getElementById('assistantPageMessages');
    var widgetPanel   = document.getElementById('aiWidgetPanel');
    var widgetToggle  = document.getElementById('aiWidgetToggleBtn');

    if (!pageContainer && !widgetPanel) return;

    function getCsrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatAssistantText(raw) {
        var safe = escapeHtml(raw);
        // Bold **text**
        safe = safe.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
        // Inline `code`
        safe = safe.replace(/`([^`]+)`/g, '<code class="px-1 py-0.5 rounded bg-slate-200/70 text-slate-800 text-xs font-mono">$1</code>');
        // Line breaks
        safe = safe.replace(/\n/g, '<br>');
        return safe;
    }

    function renderMessages(container, history) {
        if (!container) return;
        if (!history || history.length === 0) {
            container.innerHTML =
                '<div class="flex items-start gap-2.5">' +
                    '<div class="w-7 h-7 rounded-full bg-teal-700 text-white flex items-center justify-center shrink-0 mt-0.5 text-xs font-bold">AI</div>' +
                    '<div class="bg-white border border-slate-200 rounded-2xl rounded-tl-sm px-3.5 py-2.5 text-slate-700 text-sm shadow-xs max-w-[85%]">' +
                        'Hi! I am <strong>Campus AI</strong>. Ask me anything about your university life — exam routines, CGPA &amp; retakes, thesis/FYP, coding assignments, faculty emails, stress, or DeskShare study spaces.' +
                    '</div>' +
                '</div>';
            return;
        }

        container.innerHTML = history.map(function (item) {
            var isUser = item.role === 'user';
            if (isUser) {
                return '<div class="flex justify-end">' +
                    '<div class="bg-teal-700 text-white rounded-2xl rounded-tr-sm px-3.5 py-2.5 text-sm shadow-xs max-w-[85%]">' +
                        escapeHtml(item.content) +
                    '</div>' +
                '</div>';
            }
            return '<div class="flex items-start gap-2.5">' +
                '<div class="w-7 h-7 rounded-full bg-teal-700 text-white flex items-center justify-center shrink-0 mt-0.5 text-xs font-bold">AI</div>' +
                '<div class="bg-white border border-slate-200 rounded-2xl rounded-tl-sm px-3.5 py-2.5 text-slate-700 text-sm shadow-xs max-w-[85%] leading-relaxed">' +
                    formatAssistantText(item.content) +
                '</div>' +
            '</div>';
        }).join('');

        container.scrollTop = container.scrollHeight;
    }

    function renderSuggestions(container, suggestions, onSelect) {
        if (!container) return;
        if (!suggestions || suggestions.length === 0) {
            container.innerHTML = '';
            return;
        }
        container.innerHTML = suggestions.map(function (s) {
            return '<button type="button" class="ai-suggestion-chip text-xs px-2.5 py-1 rounded-full bg-teal-50 text-teal-700 hover:bg-teal-100 border border-teal-200 transition-colors text-left">' +
                escapeHtml(s) +
            '</button>';
        }).join('');

        container.querySelectorAll('.ai-suggestion-chip').forEach(function (btn) {
            btn.addEventListener('click', function () {
                onSelect(btn.textContent);
            });
        });
    }

    function appendTyping(container) {
        if (!container) return;
        var el = document.createElement('div');
        el.className = 'ai-typing-indicator flex items-start gap-2.5';
        el.innerHTML = '<div class="w-7 h-7 rounded-full bg-teal-700 text-white flex items-center justify-center shrink-0 mt-0.5 text-xs font-bold">AI</div>' +
            '<div class="bg-white border border-slate-200 rounded-2xl rounded-tl-sm px-3.5 py-2.5 text-slate-500 text-xs italic shadow-xs">Thinking...</div>';
        container.appendChild(el);
        container.scrollTop = container.scrollHeight;
    }

    function syncAll(history, suggestions) {
        renderMessages(pageContainer, history);
        renderMessages(document.getElementById('aiWidgetMessages'), history);
        renderSuggestions(document.getElementById('assistantPageSuggestions'), suggestions, function (txt) {
            sendChat(txt);
        });
        renderSuggestions(document.getElementById('aiWidgetSuggestions'), suggestions, function (txt) {
            sendChat(txt);
        });
    }

    function loadHistory() {
        fetch(apiUrl, { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data && data.ok) {
                    syncAll(data.history || [], data.suggestions || []);
                }
            })
            .catch(function () {});
    }

    var isSending = false;
    function sendChat(message) {
        var trimmed = (message || '').trim();
        if (!trimmed || isSending) return;
        isSending = true;

        appendTyping(pageContainer);
        appendTyping(document.getElementById('aiWidgetMessages'));

        fetch(apiUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': getCsrfToken()
            },
            body: JSON.stringify({ action: 'send', message: trimmed })
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            isSending = false;
            if (data && data.ok) {
                syncAll(data.history || [], data.suggestions || []);
            } else {
                loadHistory();
            }
        })
        .catch(function () {
            isSending = false;
            loadHistory();
        });
    }

    function clearChat() {
        fetch(apiUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': getCsrfToken()
            },
            body: JSON.stringify({ action: 'clear' })
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (data && data.ok) {
                syncAll([], data.suggestions || []);
            }
        })
        .catch(function () {});
    }

    // Dedicated page bindings
    var pageForm  = document.getElementById('assistantPageForm');
    var pageInput = document.getElementById('assistantPageInput');
    if (pageForm && pageInput) {
        pageForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var val = pageInput.value;
            pageInput.value = '';
            sendChat(val);
        });
        pageInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                pageForm.dispatchEvent(new Event('submit'));
            }
        });
    }
    var pageClear = document.getElementById('assistantPageClearBtn');
    if (pageClear) {
        pageClear.addEventListener('click', clearChat);
    }
    document.querySelectorAll('.ai-topic-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            sendChat(btn.getAttribute('data-ai-prompt'));
        });
    });

    // Floating widget bindings
    if (widgetToggle && widgetPanel) {
        widgetToggle.addEventListener('click', function () {
            widgetPanel.classList.toggle('hidden');
            if (!widgetPanel.classList.contains('hidden')) {
                var inp = document.getElementById('aiWidgetInput');
                if (inp) inp.focus();
            }
        });
    }
    var widgetClose = document.getElementById('aiWidgetCloseBtn');
    if (widgetClose && widgetPanel) {
        widgetClose.addEventListener('click', function () {
            widgetPanel.classList.add('hidden');
        });
    }
    var widgetClear = document.getElementById('aiWidgetClearBtn');
    if (widgetClear) {
        widgetClear.addEventListener('click', clearChat);
    }
    var widgetForm  = document.getElementById('aiWidgetForm');
    var widgetInput = document.getElementById('aiWidgetInput');
    if (widgetForm && widgetInput) {
        widgetForm.addEventListener('submit', function (e) {
            e.preventDefault();
            var val = widgetInput.value;
            widgetInput.value = '';
            sendChat(val);
        });
    }

    loadHistory();
}

document.addEventListener('DOMContentLoaded', initCampusAssistant);
