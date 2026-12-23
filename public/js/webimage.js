/* WebImage: uploader + editor (Cropper.js + SVG overlay preview). Loaded by the converter component.
 * The editor mirrors App\Services\ImageProcessor: rotate → flip → crop (fractions of the rotated image)
 * → adjustments (CSS filters) → overlays (fractions of the crop frame). */
(function () {
    'use strict';

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }

    // ------------------------------------------------------------------ converter / uploader
    window.wiConverter = function (opts) {
        return {
            over: false,
            uploads: [],
            seq: 0,
            active: 0,
            queue: [],
            batch: null,
            humanOpen: false,
            humanReject: null,
            humanError: '',
            needsHuman: !!opts.needsHuman,
            init: function () {
                var self = this;
                // convert() asks for the check when the session's one expired
                this.$wire.on('wi-human-needed', function () {
                    self.needsHuman = true;
                    self.humanGate().then(function () { self.$wire.convert(); }).catch(function () {});
                });
            },
            /** Turnstile once per session for guests, before the first upload (never on page view). */
            humanGate: function () {
                var self = this;
                if (!this.needsHuman || !opts.siteKey) return Promise.resolve();
                this.humanOpen = true;
                this.humanError = '';
                return new Promise(function (resolve, reject) {
                    self.humanReject = reject; // settled by cancelHuman() when the visitor closes the modal
                    window.wiLoadTurnstile().then(function () {
                        self.$nextTick(function () {
                            var box = self.$refs.human;
                            box.innerHTML = '';
                            turnstile.render(box, {
                                sitekey: opts.siteKey, action: 'upload',
                                theme: document.body.classList.contains('wl-dark') ? 'dark' : 'light',
                                callback: function (token) {
                                    fetch('/human-check', {
                                        method: 'POST',
                                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
                                        body: JSON.stringify({ token: token })
                                    }).then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return [r.ok, j, r.status]; }); })
                                      .then(function (res) {
                                          if (res[0] && res[1].ok) { self.needsHuman = false; self.humanOpen = false; resolve(); }
                                          else if (res[2] === 403) { self.humanError = opts.texts.failed; } // blocked: do not loop
                                          else { self.humanError = (res[1] && res[1].error) || opts.texts.failed; turnstile.reset(box); }
                                      })
                                      .catch(function () { self.humanError = opts.texts.failed; });
                                },
                                // Cloudflare could not run the check (blocked script, network): say so instead of spinning forever
                                'error-callback': function () { self.humanError = opts.texts.humanLoad; }
                            });
                        });
                    }).catch(function () { self.humanError = opts.texts.humanLoad; reject(); });
                });
            },
            cancelHuman: function () {
                this.humanOpen = false; this.queue = []; this.uploads = [];
                if (this.humanReject) { this.humanReject(new Error('cancelled')); this.humanReject = null; }
            },
            addFiles: async function (list) {
                var files = Array.prototype.slice.call(list || []);
                if (!files.length || opts.locked) return;
                var self = this;
                if (this.needsHuman) {
                    try { await this.humanGate(); } catch (e) { return; }
                }
                var room = opts.maxFiles - this.countNow() - this.queue.length - this.active;
                files.forEach(function (f, i) {
                    var u = { id: ++self.seq, name: f.name, progress: 0, error: null };
                    var ok = /\.(jpe?g|png|webp)$/i.test(f.name) || /^image\/(jpeg|png|webp)$/.test(f.type);
                    if (!ok) u.error = opts.texts.type;
                    else if (f.size > opts.maxBytes) u.error = f.name + ' ' + opts.texts.size;
                    else if (i >= room) u.error = opts.texts.many;
                    self.uploads.push(u);
                    if (!u.error) self.queue.push({ u: u, f: f });
                });
                if (!this.queue.length) return;
                try {
                    this.batch = await this.$wire.ensureBatch();
                } catch (e) {
                    this.queue.forEach(function (q) { q.u.error = opts.texts.failed; });
                    this.queue = [];
                    return;
                }
                this.pump();
            },
            countNow: function () {
                return document.querySelectorAll('.wi-grid .wi-file').length;
            },
            pump: function () {
                var self = this;
                while (this.active < 2 && this.queue.length) {
                    (function (job) {
                        self.active++;
                        self.send(job).finally(function () {
                            self.active--;
                            if (!self.queue.length && !self.active) self.$wire.$refresh();
                            self.pump();
                        });
                    })(this.queue.shift());
                }
            },
            send: function (job) {
                var self = this;
                return new Promise(function (resolve) {
                    var fd = new FormData();
                    fd.append('file', job.f);
                    var x = new XMLHttpRequest();
                    x.open('POST', '/b/' + self.batch + '/upload');
                    x.setRequestHeader('X-CSRF-TOKEN', csrf());
                    x.setRequestHeader('Accept', 'application/json');
                    x.upload.onprogress = function (e) { if (e.lengthComputable) job.u.progress = Math.round(e.loaded / e.total * 100); };
                    x.onload = function () {
                        var res = null;
                        try { res = JSON.parse(x.responseText); } catch (e) {}
                        if (x.status >= 200 && x.status < 300 && res && res.ok) {
                            self.uploads = self.uploads.filter(function (u) { return u.id !== job.u.id; });
                            if (self.queue.length) self.$wire.$refresh();
                        } else if (x.status === 403 && res && res.human === false) {
                            // the human check expired: ask again, then retry this file
                            self.needsHuman = true;
                            self.humanGate().then(function () { self.queue.unshift(job); self.pump(); }).catch(function () {});
                        } else {
                            job.u.error = (res && (res.error || res.message)) || (x.status === 413 ? job.f.name + ' ' + opts.texts.size : opts.texts.failed);
                        }
                        resolve();
                    };
                    x.onerror = function () { job.u.error = opts.texts.failed; resolve(); };
                    x.send(fd);
                });
            },
            dismiss: function (id) {
                this.uploads = this.uploads.filter(function (u) { return u.id !== id; });
            },
            copy: function (text) {
                var done = function () { if (window.wiToast) wiToast('success', opts.texts.copied); };
                if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text.trim()).then(done);
                else {
                    var t = document.createElement('textarea');
                    t.value = text.trim(); document.body.appendChild(t); t.select();
                    try { document.execCommand('copy'); done(); } catch (e) {}
                    t.remove();
                }
            }
        };
    };

    // ------------------------------------------------------------------ editor
    var ASPECTS = {
        original: null, free: NaN, '1:1': 1, '4:3': 4 / 3, '3:2': 3 / 2, '16:9': 16 / 9, '9:16': 9 / 16, '4:5': 4 / 5,
        og: 1200 / 630, twitter: 16 / 9, hero: 16 / 9, blog: 3 / 2
    };

    function overlayDefaults(type) {
        return { type: type, x: 0, y: 0, w: 1, h: 1, color: '#000000', opacity: 40, feather: 0, invert: false, radius: 12, direction: 'to-bottom' };
    }

    window.wiOverlayPresets = {
        darken: { type: 'full', opacity: 40 },
        bottom: { type: 'gradient', x: 0, y: 0.4, w: 1, h: 0.6, direction: 'to-bottom', opacity: 80 },
        top: { type: 'gradient', x: 0, y: 0, w: 1, h: 0.5, direction: 'to-top', opacity: 70 },
        left: { type: 'gradient', x: 0, y: 0, w: 0.65, h: 1, direction: 'to-left', opacity: 75 },
        box: { type: 'rounded', x: 0.08, y: 0.58, w: 0.84, h: 0.32, opacity: 55, radius: 10 },
        spot: { type: 'circle', x: 0.25, y: 0.1, w: 0.5, h: 0.8, invert: true, feather: 25, opacity: 60 },
        vignette: { type: 'vignette', opacity: 60 },
        rect: { type: 'rect', x: 0.2, y: 0.2, w: 0.6, h: 0.6 },
        square: { type: 'square', x: 0.3, y: 0.3, w: 0.4, h: 0.4 },
        circle: { type: 'circle', x: 0.3, y: 0.3, w: 0.4, h: 0.4 },
        ellipse: { type: 'ellipse', x: 0.2, y: 0.25, w: 0.6, h: 0.5 },
        rounded: { type: 'rounded', x: 0.2, y: 0.25, w: 0.6, h: 0.5 }
    };

    function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

    /** SVG markup for the overlay stack over a W×H frame (display pixels). */
    window.wiOverlaySvg = function (overlays, W, H, selected) {
        var defs = '', body = '', sel = '';
        overlays.forEach(function (o, i) {
            var x = o.x * W, y = o.y * H, w = o.w * W, h = o.h * H, op = (o.opacity / 100).toFixed(3), c = esc(o.color);
            var min = Math.min(w, h), cx = x + w / 2, cy = y + h / 2;
            var blur = o.feather ? o.feather / 100 * Math.min(W, H) * 0.25 : 0;
            var f = blur ? ' filter="url(#wf' + i + ')"' : '';
            if (blur) defs += '<filter id="wf' + i + '" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="' + blur.toFixed(2) + '"/></filter>';
            function shape(fill) {
                switch (o.type) {
                    case 'square': return '<rect x="' + (cx - min / 2) + '" y="' + (cy - min / 2) + '" width="' + min + '" height="' + min + '" fill="' + fill + '"' + f + '/>';
                    case 'circle': return '<circle cx="' + cx + '" cy="' + cy + '" r="' + (min / 2) + '" fill="' + fill + '"' + f + '/>';
                    case 'ellipse': return '<ellipse cx="' + cx + '" cy="' + cy + '" rx="' + (w / 2) + '" ry="' + (h / 2) + '" fill="' + fill + '"' + f + '/>';
                    case 'rounded': var r = min * o.radius / 100; return '<rect x="' + x + '" y="' + y + '" width="' + w + '" height="' + h + '" rx="' + r + '" ry="' + r + '" fill="' + fill + '"' + f + '/>';
                    default: return '<rect x="' + x + '" y="' + y + '" width="' + w + '" height="' + h + '" fill="' + fill + '"' + f + '/>';
                }
            }
            var g = '<g data-i="' + i + '" class="wi-ov-item">';
            if (o.type === 'full') {
                g += '<rect x="0" y="0" width="' + W + '" height="' + H + '" fill="' + c + '" opacity="' + op + '"/>';
            } else if (o.type === 'vignette') {
                // matches ImageMagick radial-gradient (diagonal extent) raised to the power 1.6
                defs += '<radialGradient id="wv' + i + '" gradientUnits="userSpaceOnUse" cx="' + W / 2 + '" cy="' + H / 2 + '" r="' + Math.sqrt(W * W + H * H) / 2 + '">';
                [0, 0.2, 0.4, 0.6, 0.8, 1].forEach(function (t) { defs += '<stop offset="' + t + '" stop-color="' + c + '" stop-opacity="' + Math.pow(t, 1.6).toFixed(3) + '"/>'; });
                defs += '</radialGradient>';
                g += '<rect x="0" y="0" width="' + W + '" height="' + H + '" fill="url(#wv' + i + ')" opacity="' + op + '"/>';
            } else if (o.type === 'gradient') {
                var d = { 'to-bottom': [0, 0, 0, 1], 'to-top': [0, 1, 0, 0], 'to-right': [0, 0, 1, 0], 'to-left': [1, 0, 0, 0] }[o.direction] || [0, 0, 0, 1];
                defs += '<linearGradient id="wg' + i + '" x1="' + d[0] + '" y1="' + d[1] + '" x2="' + d[2] + '" y2="' + d[3] + '"><stop offset="0" stop-color="' + c + '" stop-opacity="0"/><stop offset="1" stop-color="' + c + '" stop-opacity="1"/></linearGradient>';
                g += '<g opacity="' + op + '"><rect x="' + x + '" y="' + y + '" width="' + w + '" height="' + h + '" fill="url(#wg' + i + ')"/>';
                // past the end of the gradient the colour stays solid, within the same band
                var a = { 'to-bottom': [x, y + h, w, H - y - h], 'to-top': [x, 0, w, y], 'to-right': [x + w, y, W - x - w, h], 'to-left': [0, y, x, h] }[o.direction];
                if (a && a[2] > 0 && a[3] > 0) g += '<rect x="' + a[0] + '" y="' + a[1] + '" width="' + a[2] + '" height="' + a[3] + '" fill="' + c + '"/>';
                g += '</g>';
            } else if (o.invert) {
                defs += '<mask id="wm' + i + '"><rect x="0" y="0" width="' + W + '" height="' + H + '" fill="white"/>' + shape('black') + '</mask>';
                g += '<rect x="0" y="0" width="' + W + '" height="' + H + '" fill="' + c + '" opacity="' + op + '" mask="url(#wm' + i + ')"/>';
                g += '<rect x="' + x + '" y="' + y + '" width="' + w + '" height="' + h + '" fill="transparent"/>'; // grab area
            } else {
                g += '<g opacity="' + op + '">' + shape(c) + '</g>';
                g += '<rect x="' + x + '" y="' + y + '" width="' + w + '" height="' + h + '" fill="transparent"/>';
            }
            g += '</g>';
            body += g;
            if (selected === i && o.type !== 'full' && o.type !== 'vignette') {
                sel = '<rect class="wi-ov-sel" x="' + x + '" y="' + y + '" width="' + w + '" height="' + h + '" data-i="' + i + '"/>'
                    + '<circle class="wi-ov-handle" data-handle="' + i + '" cx="' + (x + w) + '" cy="' + (y + h) + '" r="9"/>';
            }
        });
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' + W + '" height="' + H + '" viewBox="0 0 ' + W + ' ' + H + '"><defs>' + defs + '</defs>' + body + sel + '</svg>';
    };

    /** Rotate (clockwise) then flip, like the server (rotateImage → flopImage → flipImage). */
    function transformImage(src, rotate, flipH, flipV) {
        return new Promise(function (resolve, reject) {
            if (!rotate && !flipH && !flipV) { resolve(src); return; }
            var img = new Image();
            img.onload = function () {
                var sw = img.naturalWidth, sh = img.naturalHeight, swap = rotate === 90 || rotate === 270;
                var c = document.createElement('canvas');
                c.width = swap ? sh : sw; c.height = swap ? sw : sh;
                var ctx = c.getContext('2d');
                ctx.translate(c.width / 2, c.height / 2);
                ctx.scale(flipH ? -1 : 1, flipV ? -1 : 1);
                ctx.rotate(rotate * Math.PI / 180);
                ctx.drawImage(img, -sw / 2, -sh / 2);
                c.toBlob(function (b) { resolve(URL.createObjectURL(b)); }, 'image/webp', 0.92);
            };
            img.onerror = reject;
            img.src = src;
        });
    }

    window.wiEditor = function ($wire) {
        return {
            isOpen: false,
            saving: false,
            scope: 'image',
            img: null,
            tab: 'crop',
            aspect: 'original',
            rotate: 0, flipH: false, flipV: false,
            adjust: {},
            overlays: [],
            selected: null,
            cropper: null,
            cropInfo: '',
            objectUrl: null,
            pendingRect: null,
            ovEl: null,
            drag: null,

            open: function (d) {
                this.scope = d.scope || 'image';
                this.img = d.image;
                var crop = d.image.crop || {}, adj = d.image.adjust || {};
                this.aspect = crop.aspect || 'original';
                this.pendingRect = crop.rect || null;
                this.rotate = adj.rotate || 0; this.flipH = !!adj.flip_h; this.flipV = !!adj.flip_v;
                this.adjust = {
                    brightness: adj.brightness || 0, contrast: adj.contrast || 0, saturation: adj.saturation || 0,
                    blur: adj.blur || 0, grayscale: !!adj.grayscale
                };
                this.overlays = (d.image.overlays || []).map(function (o) { return Object.assign(overlayDefaults(o.type), o); });
                this.selected = null;
                this.tab = this.scope === 'all' && this.overlays.length ? 'overlays' : 'crop';
                this.isOpen = true;
                document.body.classList.add('wi-noscroll');
                var self = this;
                this.$nextTick(function () { self.build(); });
            },

            close: function () {
                this.isOpen = false;
                document.body.classList.remove('wi-noscroll');
                this.destroy();
            },

            destroy: function () {
                if (this.cropper) { this.cropper.destroy(); this.cropper = null; }
                if (this.objectUrl) { URL.revokeObjectURL(this.objectUrl); this.objectUrl = null; }
                this.ovEl = null;
            },

            build: function () {
                var self = this;
                transformImage(this.img.preview, this.rotate, this.flipH, this.flipV).then(function (url) {
                    self.destroy();
                    if (url !== self.img.preview) self.objectUrl = url;
                    var el = self.$refs.img;
                    el.src = url;
                    self.cropper = new Cropper(el, {
                        viewMode: 1,
                        dragMode: 'none',
                        autoCropArea: 1,
                        background: true,
                        zoomable: false,
                        movable: false,
                        rotatable: false,
                        scalable: false,
                        responsive: true,
                        toggleDragModeOnDblclick: false,
                        cropBoxMovable: self.scope !== 'all',
                        cropBoxResizable: self.scope !== 'all',
                        aspectRatio: self.ratio(),
                        ready: function () {
                            if (self.pendingRect && self.scope !== 'all') {
                                var d = self.cropper.getImageData();
                                self.cropper.setData({
                                    x: self.pendingRect.x * d.naturalWidth, y: self.pendingRect.y * d.naturalHeight,
                                    width: self.pendingRect.w * d.naturalWidth, height: self.pendingRect.h * d.naturalHeight
                                });
                            }
                            self.pendingRect = null;
                            self.mountOverlay();
                            self.applyFilters();
                            self.setTab(self.tab);
                        },
                        cropstart: function () { if (self.aspect === 'original') self.aspect = 'free'; },
                        crop: function () { self.renderOverlay(); self.updateInfo(); }
                    });
                });
            },

            ratio: function () {
                if (this.aspect === 'original') {
                    return NaN; // full image
                }
                var r = ASPECTS[this.aspect];
                return r === undefined ? NaN : r;
            },

            setAspect: function (a) {
                this.aspect = a;
                if (!this.cropper) return;
                this.cropper.setAspectRatio(this.ratio());
                if (a === 'original') {
                    var d = this.cropper.getImageData();
                    this.cropper.setData({ x: 0, y: 0, width: d.naturalWidth, height: d.naturalHeight });
                }
            },

            rotateBy: function (deg) {
                this.rotate = (this.rotate + deg + 360) % 360;
                this.pendingRect = null;
                this.build();
            },
            flip: function (axis) {
                if (axis === 'h') this.flipH = !this.flipH; else this.flipV = !this.flipV;
                this.pendingRect = null;
                this.build();
            },

            setTab: function (t) {
                this.tab = t;
                if (!this.cropper) return;
                if (t === 'overlays') {
                    this.cropper.disable();
                    if (this.ovEl) this.ovEl.classList.add('is-active');
                } else {
                    this.cropper.enable();
                    if (this.ovEl) this.ovEl.classList.remove('is-active');
                    this.selected = null;
                    this.renderOverlay();
                }
            },

            updateInfo: function () {
                if (!this.cropper) return;
                var d = this.cropper.getData(true), i = this.cropper.getImageData();
                var swap = this.rotate === 90 || this.rotate === 270;
                var ow = swap ? this.img.height : this.img.width;
                var k = ow && i.naturalWidth ? ow / i.naturalWidth : 1;
                this.cropInfo = Math.round(d.width * k) + ' × ' + Math.round(d.height * k) + ' px';
            },

            // --- adjustments (CSS filters on the cropper images, like the server's) ---
            filterCss: function () {
                var a = this.adjust, box = this.cropper ? this.cropper.getCropBoxData() : { width: 600 };
                var parts = [];
                if (a.brightness) parts.push('brightness(' + (1 + a.brightness / 100) + ')');
                if (a.contrast) parts.push('contrast(' + (1 + a.contrast / 100) + ')');
                if (a.saturation) parts.push('saturate(' + (1 + a.saturation / 100) + ')');
                if (a.grayscale) parts.push('grayscale(1)');
                if (a.blur) parts.push('blur(' + (a.blur / 1000 * box.width).toFixed(2) + 'px)');
                return parts.join(' ');
            },
            applyFilters: function () {
                var css = this.filterCss();
                this.$refs.stage.querySelectorAll('.cropper-canvas img, .cropper-view-box img').forEach(function (i) { i.style.filter = css; });
            },
            resetAdjust: function () {
                this.adjust = { brightness: 0, contrast: 0, saturation: 0, blur: 0, grayscale: false };
                this.applyFilters();
            },

            // --- overlays ---
            mountOverlay: function () {
                var box = this.$refs.stage.querySelector('.cropper-crop-box');
                if (!box) return;
                var el = document.createElement('div');
                el.className = 'wi-ov';
                box.appendChild(el);
                this.ovEl = el;
                var self = this;
                el.addEventListener('pointerdown', function (e) { self.pointerDown(e); });
                el.addEventListener('pointermove', function (e) { self.pointerMove(e); });
                el.addEventListener('pointerup', function (e) { self.pointerUp(e); });
                el.addEventListener('pointercancel', function (e) { self.pointerUp(e); });
                this.renderOverlay();
            },
            renderOverlay: function () {
                if (!this.ovEl || !this.cropper) return;
                var b = this.cropper.getCropBoxData();
                this.ovEl.innerHTML = window.wiOverlaySvg(this.overlays, Math.max(1, b.width), Math.max(1, b.height), this.tab === 'overlays' ? this.selected : null);
                this.applyFilters();
            },
            addOverlay: function (key) {
                if (this.overlays.length >= 5) return;
                var p = window.wiOverlayPresets[key];
                this.overlays.push(Object.assign(overlayDefaults(p.type), p));
                this.selected = this.overlays.length - 1;
                this.setTab('overlays');
                this.renderOverlay();
            },
            removeOverlay: function (i) {
                this.overlays.splice(i, 1);
                this.selected = null;
                this.renderOverlay();
            },
            moveOverlay: function (i, dir) {
                var j = i + dir;
                if (j < 0 || j >= this.overlays.length) return;
                var t = this.overlays[i]; this.overlays.splice(i, 1); this.overlays.splice(j, 0, t);
                this.selected = j;
                this.renderOverlay();
            },
            point: function (e) {
                var r = this.ovEl.getBoundingClientRect();
                return { x: (e.clientX - r.left) / r.width, y: (e.clientY - r.top) / r.height };
            },
            pointerDown: function (e) {
                if (this.tab !== 'overlays') return;
                var t = e.target, h = t.getAttribute('data-handle'), g = t.closest('[data-i]');
                var p = this.point(e);
                if (h !== null) {
                    this.drag = { mode: 'resize', i: +h, start: p, orig: Object.assign({}, this.overlays[+h]) };
                } else if (g) {
                    var i = +g.getAttribute('data-i');
                    this.selected = i;
                    var o = this.overlays[i];
                    this.drag = o.type === 'full' || o.type === 'vignette' ? null : { mode: 'move', i: i, start: p, orig: Object.assign({}, o) };
                    this.renderOverlay();
                } else {
                    this.selected = null;
                    this.renderOverlay();
                    return;
                }
                this.ovEl.setPointerCapture(e.pointerId);
                e.preventDefault();
            },
            pointerMove: function (e) {
                if (!this.drag) return;
                var p = this.point(e), d = this.drag, o = this.overlays[d.i];
                var dx = p.x - d.start.x, dy = p.y - d.start.y;
                var clamp = function (v, a, b) { return Math.max(a, Math.min(b, v)); };
                if (d.mode === 'move') {
                    o.x = clamp(d.orig.x + dx, 0, 1 - o.w);
                    o.y = clamp(d.orig.y + dy, 0, 1 - o.h);
                } else {
                    o.w = clamp(d.orig.w + dx, 0.02, 1 - o.x);
                    o.h = clamp(d.orig.h + dy, 0.02, 1 - o.y);
                }
                this.renderOverlay();
            },
            pointerUp: function () { this.drag = null; },

            // --- save ---
            result: function () {
                var rect = null;
                if (this.cropper && this.aspect !== 'original' && this.scope !== 'all') {
                    var d = this.cropper.getData(), i = this.cropper.getImageData();
                    rect = { x: d.x / i.naturalWidth, y: d.y / i.naturalHeight, w: d.width / i.naturalWidth, h: d.height / i.naturalHeight };
                    if (rect.x < 0.001 && rect.y < 0.001 && rect.w > 0.999 && rect.h > 0.999) rect = null;
                }
                var aspect = this.aspect;
                if (aspect === 'free' && !rect) aspect = 'original';
                if (this.scope === 'all' && aspect === 'free') aspect = 'original';
                return {
                    crop: { aspect: aspect, rect: rect },
                    adjust: Object.assign({}, this.adjust, { rotate: this.rotate, flip_h: this.flipH, flip_v: this.flipV }),
                    overlays: JSON.parse(JSON.stringify(this.overlays))
                };
            },
            save: async function () {
                this.saving = true;
                try {
                    await $wire.saveEdit(this.img.uuid, this.scope, this.result());
                    this.close();
                } finally {
                    this.saving = false;
                }
            }
        };
    };
})();
