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
