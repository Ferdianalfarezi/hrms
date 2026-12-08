{{--
    JS untuk hrms.kendaraan.partials.karyawan-select. Daftar diambil dari server saat dibuka / diketik,
    nilai terpilih dikirim sebagai input hidden (name, atau name[] kalau multiple).
--}}
<script>
    (function () {
        var cache = {};

        function fetchOptions(url, query, exclude) {
            var full = url + (url.indexOf('?') === -1 ? '?' : '&') + new URLSearchParams({ q: query, exclude: exclude.join(',') }).toString();
            if (!cache[full]) {
                cache[full] = fetch(full, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                    .then(function (response) {
                        if (!response.ok) throw new Error(response.status);
                        return response.json();
                    })
                    .catch(function (error) { delete cache[full]; throw error; });
            }
            return cache[full];
        }

        document.querySelectorAll('[data-karyawan-select]').forEach(function (select) {
            var multiple = select.hasAttribute('data-multiple');
            var required = select.hasAttribute('data-required');
            var name = select.dataset.name;
            var url = select.dataset.url;
            var box = select.querySelector('.ks-box');
            var search = select.querySelector('.kp-search');
            var chips = select.querySelector('.kp-chips');
            var list = select.querySelector('.kp-list');
            var inputs = select.querySelector('.ks-inputs');
            var placeholder = search.placeholder;
            var selected = [];
            var shown = [];
            var active = 0;
            var timer = null;
            var request = 0;

            try { selected = JSON.parse(select.dataset.selected || '[]'); } catch (error) { selected = []; }
            if (!multiple) selected = selected.slice(0, 1);

            function render() {
                inputs.innerHTML = '';
                selected.forEach(function (item) {
                    var input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = multiple ? name + '[]' : name;
                    input.value = item.id;
                    inputs.appendChild(input);
                });

                chips.innerHTML = '';
                selected.forEach(function (item, index) {
                    var chip = document.createElement('span');
                    chip.className = 'kp-chip' + (multiple ? '' : ' ks-single');
                    chip.textContent = item.nama;
                    chip.title = item.info || '';
                    var remove = document.createElement('button');
                    remove.type = 'button';
                    remove.textContent = '×';
                    remove.setAttribute('aria-label', __t('Hapus') + ' ' + item.nama);
                    remove.addEventListener('click', function (event) {
                        event.stopPropagation();
                        selected.splice(index, 1);
                        render();
                        search.focus();
                    });
                    chip.appendChild(remove);
                    chips.appendChild(chip);
                });

                // Single: kotak pencarian disembunyikan setelah ada pilihan (klik kotak untuk mengganti).
                search.hidden = !multiple && selected.length > 0 && list.hidden;
                search.placeholder = multiple && selected.length ? __t('Tambah penumpang...') : placeholder;
                // Browser menolak submit kalau isian wajib belum dipilih.
                search.required = required && selected.length === 0;
            }

            function close() {
                clearTimeout(timer);
                request++;
                list.hidden = true;
                select.classList.remove('open');
                search.setAttribute('aria-expanded', 'false');
                search.value = '';
                render();
            }

            function message(text) {
                list.innerHTML = '';
                var empty = document.createElement('div');
                empty.className = 'kp-empty';
                empty.textContent = text;
                list.appendChild(empty);
                list.hidden = false;
            }

            function renderList() {
                active = Math.min(active, Math.max(shown.length - 1, 0));
                if (!shown.length) return message(__t('Karyawan tidak ditemukan.'));

                list.innerHTML = '';
                shown.forEach(function (option, index) {
                    var item = document.createElement('div');
                    item.className = 'kp-item' + (index === active ? ' active' : '');
                    item.setAttribute('role', 'option');
                    var nama = document.createElement('b');
                    nama.textContent = option.nama;
                    var info = document.createElement('small');
                    info.textContent = option.info;
                    item.append(nama, info);
                    // mousedown (bukan click) supaya kolom pencarian tidak blur duluan.
                    item.addEventListener('mousedown', function (event) {
                        event.preventDefault();
                        pick(option);
                    });
                    list.appendChild(item);
                });
                list.hidden = false;
                var current = list.querySelector('.kp-item.active');
                if (current) current.scrollIntoView({ block: 'nearest' });
            }

            function load(delay) {
                clearTimeout(timer);
                var ticket = ++request;
                if (list.hidden || !shown.length) message(__t('Memuat...'));
                timer = setTimeout(function () {
                    var exclude = multiple ? selected.map(function (item) { return item.id; }) : [];
                    fetchOptions(url, search.value.trim(), exclude).then(function (options) {
                        if (ticket !== request) return;
                        shown = options;
                        active = 0;
                        renderList();
                    }, function () {
                        if (ticket === request) message(__t('Gagal memuat data karyawan. Coba lagi.'));
                    });
                }, delay);
            }

            function open() {
                if (!list.hidden) return;
                select.classList.add('open');
                search.hidden = false;
                search.setAttribute('aria-expanded', 'true');
                search.focus();
                load(0);
            }

            function pick(option) {
                if (multiple) {
                    selected.push(option);
                    search.value = '';
                    render();
                    load(0);
                } else {
                    selected = [option];
                    close();
                }
            }

            // Klik di mana saja dalam kotak membuka daftar (seperti dropdown biasa).
            box.addEventListener('mousedown', function (event) {
                if (event.target.closest('button')) return;
                if (event.target !== search) event.preventDefault();
                if (list.hidden) open(); else if (event.target !== search) close();
            });
            search.addEventListener('focus', open);
            search.addEventListener('input', function () { load(250); });
            search.addEventListener('blur', close);
            search.addEventListener('keydown', function (event) {
                if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                    event.preventDefault();
                    if (list.hidden) return open();
                    if (!shown.length) return;
                    active = (active + (event.key === 'ArrowDown' ? 1 : -1) + shown.length) % shown.length;
                    renderList();
                } else if (event.key === 'Enter') {
                    event.preventDefault();
                    if (!list.hidden && shown[active]) pick(shown[active]);
                } else if (event.key === 'Backspace' && search.value === '' && multiple && selected.length) {
                    selected.pop();
                    render();
                    load(0);
                } else if (event.key === 'Escape' && !list.hidden) {
                    // Tutup daftar saja, modal tetap terbuka.
                    event.preventDefault();
                    event.stopPropagation();
                    search.blur();
                }
            });

            render();
        });
    })();
</script>
