// Form laporan: pilih jenis, pratinjau foto, dan pin lokasi di peta kampus
$(document).ready(function () {
    const cfg = window.FINDIT_PICKER;

    // ---------- Jenis laporan: tampilkan ciri rahasia khusus barang temuan ----------
    function applyType() {
        const type = $('input[name="type"]:checked').val() || 'lost';
        const found = type === 'found';
        $('.secret-section').toggle(found);
        $('#item-details-summary').toggle(found);
        $('.lost-required').toggleClass('required', !found);
        if (!found) $('#item-details').attr('open', true);
        $('#photo-hint').text(found ? '(wajib untuk barang temuan)' : '(opsional, tapi sangat membantu)');
        const label = $('label[for="event_at"]');
        label.text(label.data(found ? 'label-found' : 'label-lost'));
    }
    $('input[name="type"]').on('change', applyType);
    applyType();

    function applyCategory() {
        const slug = $('#category_id option:selected').data('slug') || $('input[name="category_id"]:checked').data('slug') || '';
        $('.category-fields').each(function () {
            const show = $(this).data('slug') === slug;
            $(this).toggleClass('d-none', !show).find('input').prop('disabled', !show);
        });
        $('#brand-field').toggle(['elektronik', 'tas', 'aksesoris', ''].includes(slug));
    }
    $(document).on('change', '#category_id, input[name="category_id"]', applyCategory);
    applyCategory();

    // ---------- Hitung karakter deskripsi ----------
    $('#description').on('input', function () {
        const n = $(this).val().length;
        $('#desc-count').text(n).css('color', n >= 20 ? 'var(--found)' : '');
    }).trigger('input');

    // ---------- Pratinjau foto sebelum diunggah ----------
    $('#photo').on('change', function () {
        const files = Array.from(this.files);
        $('#photo-error').text('');
        $('#photo-previews').empty();
        if (!files.length) return;
        if (files.length > 3) {
            $('#photo-error').text('Maksimal 3 foto.');
            $(this).val('');
            return;
        }
        if (files.some(function (f) { return f.size > 2 * 1024 * 1024; })) {
            $('#photo-error').text('Ukuran foto maksimal 2 MB.');
            $(this).val('');
            return;
        }
        files.forEach(function (file, i) {
            const reader = new FileReader();
            reader.onload = function (e) {
                if (i === 0) {
                    $('#photo-preview').attr('src', e.target.result).show();
                } else {
                    $('#photo-previews').append($('<img alt="">').attr('src', e.target.result));
                }
            };
            reader.readAsDataURL(file);
        });
        $('#photo-label').text(files.length + ' foto dipilih');
        detectFromPhoto(files[0]);
    });

    function markAi($label) {
        if (!$label.find('.ai-badge').length) {
            $label.append(' <span class="ai-badge">Terisi otomatis oleh AI</span>');
        }
    }

    function fillIfEmpty(selector, value) {
        const $field = $(selector);
        if (!value || $.trim($field.val()) !== '') return;
        $field.val(value).trigger('input');
        markAi($('label[for="' + $field.attr('id') + '"]'));
    }

    $('#title, #color, #brand, #description').on('input', function (e) {
        if (e.originalEvent) {
            $('label[for="' + this.id + '"] .ai-badge').remove();
        }
    });
    $('input[name="category_id"]').on('change', function (e) {
        if (e.originalEvent) {
            $('.category-chips').prev('.form-label').find('.ai-badge').remove();
        }
    });

    function detectFromPhoto(file) {
        const url = $('#photo').data('detect-url');
        if (!url) {
            $('#detect-status').text('Deteksi otomatis tidak tersedia, isi manual.');
            return;
        }
        if ($.trim($('#title').val()) !== '' && $('input[name="category_id"]:checked').length) {
            return;
        }
        const data = new FormData();
        data.append('photo', file);
        $('#detect-sensitive').hide();
        $('#detect-status').text('Mendeteksi barang dari foto...');

        $.ajax({
            url: url,
            method: 'POST',
            data: data,
            processData: false,
            contentType: false,
            dataType: 'json',
            timeout: 20000,
        }).done(function (res) {
            if (!res.ok) {
                $('#detect-status').text(res.message);
                return;
            }
            const d = res.data;
            $('#item-details').attr('open', true);
            fillIfEmpty('#title', d.title);
            fillIfEmpty('#color', d.color);
            fillIfEmpty('#brand', d.brand);
            if ($('input[name="type"]:checked').val() !== 'found') {
                fillIfEmpty('#description', d.description);
            }
            if (d.category_slug && !$('input[name="category_id"]:checked').length) {
                $('input[name="category_id"][data-slug="' + d.category_slug + '"]').prop('checked', true).trigger('change');
                markAi($('.category-chips').prev('.form-label'));
            }
            $('#detect-status').text('Periksa lagi isian dari AI sebelum mengirim.');
            $('#detect-sensitive').toggle(!!d.sensitive);
        }).fail(function (xhr) {
            $('#detect-status').text(xhr.status === 429
                ? 'Batas 10 deteksi per jam tercapai, isi manual.'
                : 'Deteksi otomatis gagal, isi manual.');
        });
    }

    // ---------- Peta pemilih lokasi ----------
    const startLat = parseFloat($('#lat').val());
    const startLng = parseFloat($('#lng').val());
    const hasPoint = !isNaN(startLat) && !isNaN(startLng);
    const start = hasPoint ? [startLat, startLng] : cfg.center;

    const map = L.map('pick-map', { scrollWheelZoom: false }).setView(start, hasPoint ? 18 : 17);
    L.tileLayer(FINDIT_TILES.url, FINDIT_TILES.options).addTo(map);

    // Batas area kampus (lingkaran tipis sebagai panduan)
    L.circle(cfg.center, { radius: cfg.radius, color: '#C1272D', weight: 1, dashArray: '4 6', fill: false, interactive: false }).addTo(map);

    const pin = L.marker(start, {
        draggable: true,
        icon: L.divIcon({ className: 'pin-marker', html: '<i class="bi bi-geo-alt-fill"></i>', iconSize: [38, 38], iconAnchor: [19, 36] }),
    });

    function setPoint(latlng) {
        pin.setLatLng(latlng);
        if (!map.hasLayer(pin)) pin.addTo(map);
        $('#lat').val(latlng.lat.toFixed(7));
        $('#lng').val(latlng.lng.toFixed(7));
        $('#coord-text').text(latlng.lat.toFixed(5) + ', ' + latlng.lng.toFixed(5));
    }

    if (hasPoint) {
        setPoint(L.latLng(startLat, startLng));
    }

    map.on('click', function (e) { setPoint(e.latlng); });
    pin.on('dragend', function () { setPoint(pin.getLatLng()); });

    // Pilih gedung: peta terbang ke gedung dan pin dipindahkan ke sana
    $('#campus_location_id').on('change', function () {
        const opt = $(this).find(':selected');
        if (!opt.data('lat')) return;
        const latlng = L.latLng(opt.data('lat'), opt.data('lng'));
        map.flyTo(latlng, 18, { duration: 0.6 });
        setPoint(latlng);
    });

    // Cegah kirim tanpa titik lokasi
    $('#report-form').on('submit', function (e) {
        if (!$('#lat').val()) {
            e.preventDefault();
            alert('Tentukan titik lokasi di peta dulu.');
            $('html, body').animate({ scrollTop: $('#pick-map').offset().top - 120 }, 300);
        }
    });
});
