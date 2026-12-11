/*!
 * Invoice Export for Blesta — admin behaviour.
 * Vanilla JS: runs on Blesta 5 (jQuery present but unused) and Blesta 6 (no jQuery).
 */
(function () {
    'use strict';

    if (window.InvoiceExportLoaded) {
        return;
    }
    window.InvoiceExportLoaded = true;

    function ready(fn) {
        if (document.readyState !== 'loading') {
            fn();
        } else {
            document.addEventListener('DOMContentLoaded', fn);
        }
    }

    function qsa(root, selector) {
        return Array.prototype.slice.call(root.querySelectorAll(selector));
    }

    function pad(n) {
        return (n < 10 ? '0' : '') + n;
    }

    // ---------------------------------------------------------------- Export form
    function initExportForm(form) {
        var preview = document.getElementById('iex-preview');
        var updating = form.querySelector('.iex-updating');
        var busy = form.querySelector('.iex-busy');
        var url = form.getAttribute('data-preview-url');
        var timer = null;
        var sequence = 0;

        function modeRadios() {
            return qsa(form, 'input[name="period_mode"]');
        }

        function currentMode() {
            var checked = form.querySelector('input[name="period_mode"]:checked');
            return checked ? checked.value : 'month';
        }

        function setMode(mode) {
            modeRadios().forEach(function (radio) {
                radio.checked = radio.value === mode;
            });
            qsa(form, '.iex-period').forEach(function (block) {
                block.hidden = block.getAttribute('data-mode') !== mode;
            });
        }

        // Selected period as [from, to] (Y-m-d, inclusive)
        function currentRange() {
            if (currentMode() === 'month') {
                var y = parseInt(form.querySelector('#iex-year').value, 10);
                var m = parseInt(form.querySelector('#iex-month').value, 10);
                var last = new Date(Date.UTC(y, m, 0)).getUTCDate();
                return [y + '-' + pad(m) + '-01', y + '-' + pad(m) + '-' + pad(last)];
            }
            return [form.querySelector('#iex-from').value, form.querySelector('#iex-to').value];
        }

        function markPresets() {
            var range = currentRange();
            qsa(form, '.iex-preset').forEach(function (button) {
                var active = button.getAttribute('data-from') === range[0] && button.getAttribute('data-to') === range[1];
                button.classList.toggle('is-active', active);
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            });
        }

        function applyPreset(from, to) {
            var f = from.split('-');
            var t = to.split('-');
            var lastDay = new Date(Date.UTC(+t[0], +t[1], 0)).getUTCDate();
            var wholeMonth = f[0] === t[0] && f[1] === t[1] && f[2] === '01' && +t[2] === lastDay;

            // Keep both inputs in sync so switching mode later shows the same period
            form.querySelector('#iex-from').value = from;
            form.querySelector('#iex-to').value = to;

            if (wholeMonth) {
                var year = form.querySelector('#iex-year');
                var month = form.querySelector('#iex-month');
                if (!year.querySelector('option[value="' + parseInt(f[0], 10) + '"]')) {
                    var option = document.createElement('option');
                    option.value = option.textContent = parseInt(f[0], 10);
                    year.appendChild(option);
                }
                year.value = String(parseInt(f[0], 10));
                month.value = String(parseInt(f[1], 10));
                setMode('month');
            } else {
                setMode('range');
            }
        }

        function updateCounts() {
            var holder = preview.querySelector('[data-iex-categories]');
            var counts = {};
            try {
                counts = holder ? JSON.parse(holder.getAttribute('data-iex-categories')) : {};
            } catch (e) {
                counts = {};
            }
            qsa(form, '.iex-count').forEach(function (badge) {
                var category = badge.getAttribute('data-category');
                var box = form.querySelector('#iex-status-' + category);
                var show = holder && box && box.checked && Object.prototype.hasOwnProperty.call(counts, category);
                badge.hidden = !show;
                badge.textContent = show ? counts[category] : '';
            });
        }

        function setLoading(loading) {
            preview.classList.toggle('is-loading', loading);
            preview.setAttribute('aria-busy', loading ? 'true' : 'false');
            if (updating) {
                updating.hidden = !loading;
            }
        }

        function refresh() {
            var id = ++sequence;
            var data = new FormData(form);
            data.delete('do');
            setLoading(true);

            fetch(url, {
                method: 'POST',
                body: data,
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('HTTP ' + response.status);
                    }
                    return response.json();
                })
                .then(function (json) {
                    if (id !== sequence) {
                        return; // a newer request is in flight
                    }
                    preview.innerHTML = json.html || '';
                    updateCounts();
                    document.dispatchEvent(new Event('blestaAjaxComplete'));
                })
                .catch(function () {
                    if (id !== sequence) {
                        return;
                    }
                    var note = document.createElement('div');
                    note.className = 'iex-note iex-note-danger';
                    note.setAttribute('role', 'alert');
                    note.textContent = preview.getAttribute('data-error') || 'Error';
                    var old = preview.querySelector('.iex-preview-error');
                    if (old) {
                        old.remove();
                    }
                    note.classList.add('iex-preview-error');
                    preview.appendChild(note);
                })
                .then(function () {
                    if (id === sequence) {
                        setLoading(false);
                    }
                });
        }

        function schedule(delay) {
            clearTimeout(timer);
            timer = setTimeout(refresh, typeof delay === 'number' ? delay : 350);
        }

        // Period mode
        modeRadios().forEach(function (radio) {
            radio.addEventListener('change', function () {
                setMode(currentMode());
                markPresets();
                schedule(0);
            });
        });

        // Presets
        qsa(form, '.iex-preset').forEach(function (button) {
            button.addEventListener('click', function () {
                applyPreset(button.getAttribute('data-from'), button.getAttribute('data-to'));
                markPresets();
                schedule(0);
            });
        });

        // Date basis help text
        var basis = form.querySelector('#iex-basis');
        var basisHelp = form.querySelector('#iex-basis-help');
        if (basis && basisHelp) {
            basis.addEventListener('change', function () {
                var option = basis.options[basis.selectedIndex];
                basisHelp.textContent = option ? option.getAttribute('data-help') : '';
            });
        }

        // File name tokens
        var filename = form.querySelector('#iex-filename');
        qsa(form, '.iex-token').forEach(function (button) {
            button.addEventListener('click', function () {
                var token = button.getAttribute('data-token');
                var start = filename.selectionStart != null ? filename.selectionStart : filename.value.length;
                var end = filename.selectionEnd != null ? filename.selectionEnd : filename.value.length;
                filename.value = filename.value.slice(0, start) + token + filename.value.slice(end);
                filename.focus();
                filename.setSelectionRange(start + token.length, start + token.length);
                schedule();
            });
        });

        // Any change refreshes the preview
        form.addEventListener('change', function (event) {
            if (event.target && event.target.name === 'period_mode') {
                return; // handled above
            }
            markPresets();
            schedule(event.target && event.target.type === 'text' ? 350 : 0);
        });
        form.addEventListener('input', function (event) {
            if (event.target && (event.target.type === 'text' || event.target.type === 'date')) {
                markPresets();
                schedule();
            }
        });

        // Show progress while the export is built (the page navigates when done)
        form.addEventListener('submit', function (event) {
            var submitter = event.submitter || document.activeElement;
            if (!submitter || submitter.value !== 'save_defaults') {
                if (busy) {
                    busy.hidden = false;
                }
            }
        });
        window.addEventListener('pageshow', function () {
            if (busy) {
                busy.hidden = true;
            }
        });

        markPresets();
        updateCounts();
    }

    // ---------------------------------------------------------------- Archives
    function initArchives(root) {
        var auto = root.querySelector('[data-autodownload]');
        if (auto) {
            var href = auto.getAttribute('data-autodownload');
            setTimeout(function () {
                window.location.assign(href);
            }, 400);
            // Don't download again on refresh
            if (window.history && window.history.replaceState) {
                var clean = window.location.href.replace(/([?&])ready=\d+&?/, '$1').replace(/[?&]$/, '');
                window.history.replaceState(null, '', clean);
            }
        }

        root.addEventListener('click', function (event) {
            var target = event.target.closest ? event.target.closest('[data-copy], [data-iex-confirm]') : null;
            if (!target) {
                return;
            }

            if (target.hasAttribute('data-iex-confirm')) {
                if (!window.confirm(target.getAttribute('data-iex-confirm'))) {
                    event.preventDefault();
                }
                return;
            }

            var value = target.getAttribute('data-copy');
            var done = function () {
                var original = target.textContent;
                target.textContent = target.getAttribute('data-copied') || 'Copied';
                setTimeout(function () {
                    target.textContent = original;
                }, 1400);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(value).then(done);
            } else {
                var area = document.createElement('textarea');
                area.value = value;
                area.setAttribute('readonly', '');
                area.style.position = 'fixed';
                area.style.opacity = '0';
                document.body.appendChild(area);
                area.select();
                try {
                    document.execCommand('copy');
                    done();
                } catch (e) {
                    window.prompt('SHA-256', value);
                }
                document.body.removeChild(area);
            }
        });
    }

    ready(function () {
        var form = document.getElementById('iex-export-form');
        if (form) {
            initExportForm(form);
        }
        var archives = document.getElementById('iex-archives');
        if (archives) {
            initArchives(archives);
        }
    });
})();
