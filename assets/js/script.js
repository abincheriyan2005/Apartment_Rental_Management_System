/**
 * Apartment Rental Management System (ARMS) - Client-side Helpers
 * Handles UI interactions, modal controls, sidebar toggling, and alerts.
 */

document.addEventListener('DOMContentLoaded', function () {
    // 1. Mobile Sidebar Toggle
    const sidebarToggle = document.getElementById('sidebarToggle');
    const sidebar = document.getElementById('sidebar');
    if (sidebarToggle && sidebar) {
        sidebarToggle.addEventListener('click', function () {
            sidebar.classList.toggle('open');
        });

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function (e) {
            if (window.innerWidth <= 992 && 
                !sidebar.contains(e.target) && 
                !sidebarToggle.contains(e.target) && 
                sidebar.classList.contains('open')) {
                sidebar.classList.remove('open');
            }
        });
    }


    // 3. Generic Modal Triggers
    const modalTriggers = document.querySelectorAll('[data-modal-target]');
    modalTriggers.forEach(btn => {
        btn.addEventListener('click', function () {
            const targetId = this.getAttribute('data-modal-target');
            const modal = document.getElementById(targetId);
            if (modal) {
                modal.classList.add('active');
            }
        });
    });

    const modalCloses = document.querySelectorAll('.modal-close, [data-modal-close]');
    modalCloses.forEach(btn => {
        btn.addEventListener('click', function () {
            const modal = this.closest('.modal-overlay');
            if (modal) {
                modal.classList.remove('active');
            }
        });
    });

    // Close modal on backdrop click
    const modalOverlays = document.querySelectorAll('.modal-overlay');
    modalOverlays.forEach(overlay => {
        overlay.addEventListener('click', function (e) {
            if (e.target === this) {
                this.classList.remove('active');
            }
        });
    });

    // 4. Auto-dismiss Flash Alerts
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        setTimeout(() => {
            alert.style.transition = 'opacity 0.4s ease';
            alert.style.opacity = '0';
            setTimeout(() => alert.remove(), 400);
        }, 5000);
    });

    // 5. Confirmation Dialogs
    const confirmActions = document.querySelectorAll('[data-confirm]');
    confirmActions.forEach(element => {
        element.addEventListener('click', function (e) {
            const msg = this.getAttribute('data-confirm') || 'Are you sure you want to proceed?';
            if (!confirm(msg)) {
                e.preventDefault();
            }
        });
    });
});

/**
 * Multiple Photo Upload Preview with Client-side Validation & Removal
 */
function initImageUploadPreview(inputId, previewGridId, errorBoxId) {
    const input = document.getElementById(inputId);
    const previewGrid = document.getElementById(previewGridId);
    const errorBox = document.getElementById(errorBoxId);
    if (!input || !previewGrid) return;

    let dt = new DataTransfer();
    const maxFiles = 10;
    const maxSizeBytes = 5 * 1024 * 1024; // 5 MB
    const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];

    input.addEventListener('change', function () {
        if (errorBox) {
            errorBox.style.display = 'none';
            errorBox.innerText = '';
        }

        const newFiles = Array.from(this.files);
        let errors = [];

        for (let file of newFiles) {
            // Check MIME type
            if (!allowedTypes.includes(file.type)) {
                errors.push(`"${file.name}" is not a supported format. Please select JPEG, PNG, or WebP.`);
                continue;
            }
            // Check size
            if (file.size > maxSizeBytes) {
                errors.push(`"${file.name}" exceeds the 5 MB limit (${(file.size / (1024 * 1024)).toFixed(2)} MB).`);
                continue;
            }
            // Check count
            if (dt.items.length >= maxFiles) {
                errors.push(`You can upload a maximum of ${maxFiles} photos per apartment.`);
                break;
            }

            // Check duplicate by name and size
            let duplicate = false;
            for (let i = 0; i < dt.files.length; i++) {
                if (dt.files[i].name === file.name && dt.files[i].size === file.size) {
                    duplicate = true;
                    break;
                }
            }

            if (!duplicate) {
                dt.items.add(file);
            }
        }

        if (errors.length > 0 && errorBox) {
            errorBox.innerHTML = errors.join('<br>');
            errorBox.style.display = 'block';
        }

        input.files = dt.files;
        renderPreviews();
    });

    function renderPreviews() {
        previewGrid.innerHTML = '';
        if (dt.files.length === 0) {
            previewGrid.style.display = 'none';
            return;
        }
        previewGrid.style.display = 'grid';

        Array.from(dt.files).forEach((file, index) => {
            const item = document.createElement('div');
            item.className = 'photo-preview-item';

            const img = document.createElement('img');
            img.src = URL.createObjectURL(file);
            img.alt = file.name;

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'btn-remove-preview';
            removeBtn.innerHTML = '&times;';
            removeBtn.title = 'Remove this photo';
            removeBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                removeFile(index);
            });

            const badge = document.createElement('div');
            badge.className = 'preview-badge';
            badge.innerText = `${(file.size / (1024 * 1024)).toFixed(1)} MB`;

            item.appendChild(img);
            item.appendChild(removeBtn);
            item.appendChild(badge);
            previewGrid.appendChild(item);
        });
    }

    function removeFile(indexToRemove) {
        const newDt = new DataTransfer();
        for (let i = 0; i < dt.files.length; i++) {
            if (i !== indexToRemove) {
                newDt.items.add(dt.files[i]);
            }
        }
        dt = newDt;
        input.files = dt.files;
        renderPreviews();
    }
}

/**
 * Listing Photo Gallery Controller (Desktop & Mobile Responsive)
 */
function initListingGallery() {
    const mainImg = document.getElementById('galleryMainImg');
    const prevBtn = document.getElementById('galleryPrevBtn');
    const nextBtn = document.getElementById('galleryNextBtn');
    const counterBadge = document.getElementById('galleryCounter');
    const thumbItems = document.querySelectorAll('.gallery-thumb-item');

    if (!mainImg || thumbItems.length === 0) return;

    let currentIndex = 0;
    const total = thumbItems.length;

    function showImage(index) {
        if (index < 0) index = total - 1;
        if (index >= total) index = 0;
        currentIndex = index;

        const activeThumb = thumbItems[currentIndex];
        const src = activeThumb.getAttribute('data-full-src');
        if (src) {
            mainImg.style.opacity = '0.3';
            setTimeout(() => {
                mainImg.src = src;
                mainImg.style.opacity = '1';
            }, 100);
        }

        thumbItems.forEach(t => t.classList.remove('active'));
        activeThumb.classList.add('active');

        if (counterBadge) {
            counterBadge.innerText = `${currentIndex + 1} / ${total} Photos`;
        }
    }

    thumbItems.forEach(thumb => {
        thumb.addEventListener('click', function () {
            const idx = parseInt(this.getAttribute('data-index'), 10);
            showImage(idx);
        });
    });

    if (prevBtn) {
        prevBtn.addEventListener('click', () => showImage(currentIndex - 1));
    }
    if (nextBtn) {
        nextBtn.addEventListener('click', () => showImage(currentIndex + 1));
    }

    // Keyboard Arrow Keys
    document.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowLeft') showImage(currentIndex - 1);
        if (e.key === 'ArrowRight') showImage(currentIndex + 1);
    });
}

