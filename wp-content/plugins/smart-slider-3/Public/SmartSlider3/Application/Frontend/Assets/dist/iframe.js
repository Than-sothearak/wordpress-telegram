if (!window.n2SSIframeLoader) {
    (function () {
        /**
         * The loader runs in the onload attribute of the iframe, where the properties of the document come before the
         * globals, for example URL is document.URL. Globals are used through window.
         */
        var frames = [];
        window.addEventListener("message", function (e) {
            for (var i = 0; i < frames.length; i++) {
                if (frames[i] && frames[i].match(e.source, e.origin)) {
                    frames[i].message(e.data);
                }
            }
        });

        function S(frame, i) {
            this.i = i;
            this.frame = frame;

            /**
             * Firefox uses wrong window and document value in Divi (probably ReactJS related)
             */
            this.window = frame.ownerDocument.defaultView;
            this.document = this.window.document;

            this.___isRTL = this.document.documentElement.getAttribute('dir') === 'rtl';

            this._width = 0;

            this.verticalOffsetTop = [];
            this.verticalOffsetBottom = [];
        }

        S.prototype.match = function (w, origin) {
            if (w === (this.frame.contentWindow || this.frame.contentDocument) && this.isFrameOrigin(origin)) {
                this.frameContent = this.frame.contentWindow || this.frame.contentDocument;
                this.frameOrigin = origin;
                return true;
            }

            return false;
        };

        /**
         * The document in the slider iframe is on the origin of the iframe URL, or on the origin of this page.
         */
        S.prototype.isFrameOrigin = function (origin) {
            if (typeof origin !== 'string' || origin === '' || origin === 'null') {
                return false;
            }

            if (origin === this.window.location.origin) {
                return true;
            }

            try {
                return origin === new window.URL(this.frame.src, this.window.location.href).origin;
            } catch (e) {
                return false;
            }
        };

        S.prototype.message = function (data) {
            switch (data["key"]) {
                case "setLocation":
                    /**
                     * Only http and https URLs.
                     * Block comment: this script is inlined without line breaks.
                     */
                    try {
                        if (!/^https?:$/i.test(new window.URL(String(data.location), this.window.location.href).protocol)) {
                            break;
                        }
                    } catch (e) {
                        break;
                    }
                    if (typeof this.window.zajax_goto === 'function') {
                        /**
                         * @url https://wordpress.org/plugins/zajax-ajax-navigation/
                         */
                        this.window.zajax_goto(data.location);
                    } else {
                        this.window.location = data.location;
                    }
                    break;
                case "ready":
                    this.frameContent.postMessage({
                        key: "ackReady",
                        windowInnerHeight: window.innerHeight
                    }, this.frameOrigin);
                    break;
                case "option":
                    switch (data.name) {
                        case 'forceFullWidth':

                            this.document.body.style.overflowX = 'hidden';


                            this.resizeForceFullWidth();
                            this.resizeForceFullWidthCallback = this.resizeForceFullWidth.bind(this);
                            window.addEventListener('resize', this.resizeForceFullWidthCallback);

                            this.fullWidthTo = this.document.querySelector('.edit-post-visual-editor,.fl-responsive-preview .fl-builder-content');
                            this.watchWidth();

                            break;
                        case 'fullPage':
                            this.resizeFullPage();

                            this.resizeFullPageCallback = this.resizeFullPage.bind(this);
                            window.addEventListener('resize', this.resizeFullPageCallback);
                            break;
                        case 'focusOffsetTop':
                            this.verticalOffsetTop = this.querySelectorAll(data.value);
                            break;
                        case 'focusOffsetBottom':
                            this.verticalOffsetBottom = this.querySelectorAll(data.value);
                            break;
                        case 'margin':
                            /**
                             * The four margins of the slider in pixels.
                             */
                            this.frame.parentNode.style.margin = String(data.value).split(' ').slice(0, 4).map(function (value) {
                                return (parseFloat(value) || 0) + 'px';
                            }).join(' ');
                            break;
                        case 'height':
                            var height = parseFloat(data.value);
                            if (!isNaN(height)) {
                                this.frame.style.height = height + 'px';
                            }
                            requestAnimationFrame((function () {
                                this.opacity = 1;
                            }).bind(this.frame.style));
                            break;
                    }
                    break;
            }
        };

        /**
         * The elements of the focus offset selectors, which are set in the settings. A selector which is not valid
         * has no elements.
         */
        S.prototype.querySelectorAll = function (selector) {
            try {
                return this.document.querySelectorAll(selector);
            } catch (e) {
                return [];
            }
        };

        S.prototype.exists = function () {
            if (this.frame.isConnected) {
                return true;
            }

            frames[this.i] = false;

            if (this.observer) {
                this.observer.unobserve(this.fullWidthTo);
                delete this.observer;
            }

            if (this.resizeForceFullWidthCallback) {
                window.removeEventListener('resize', this.resizeForceFullWidthCallback);
            }

            if (this.resizeFullPageCallback) {
                window.removeEventListener('resize', this.resizeFullPageCallback);
            }

            return false;
        };

        S.prototype.watchWidth = function () {
            if (this.fullWidthTo) {
                var width = 0;
                this.observer = new ResizeObserver((function (entries) {
                    var entry = entries[0];
                    if (width !== entry.contentRect.width) {
                        width = entry.contentRect.width;
                        this.resizeForceFullWidth();
                    }
                }).bind(this));

                this.observer.observe(this.fullWidthTo);
            }
        };

        S.prototype.resizeForceFullWidth = function () {
            if (this.exists()) {
                var adjustOffset = 0,
                    customWidth = 0;

                if (this.fullWidthTo) {
                    var rect = this.fullWidthTo.getBoundingClientRect();
                    customWidth = rect.width;
                    if (!this.___isRTL) {
                        adjustOffset = rect.left;
                    } else {
                        adjustOffset = -customWidth + rect.right;
                    }
                }

                var windowWidth = customWidth > 0 ? customWidth : this.document.body.clientWidth,
                    cs = window.getComputedStyle(this.frame.parentNode),
                    offset;

                if (this._width - windowWidth <= 0 || this._width - windowWidth > 1) {

                    if (!this.___isRTL) {
                        offset = -this.frame.parentNode.getBoundingClientRect().left - parseInt(cs.getPropertyValue('padding-left')) - parseInt(cs.getPropertyValue('border-left-width')) + adjustOffset;
                    } else {
                        offset = windowWidth - this.frame.parentNode.getBoundingClientRect().right - parseInt(cs.getPropertyValue('padding-right')) - parseInt(cs.getPropertyValue('border-right-width')) + adjustOffset
                    }

                    if (this._offset !== offset) {
                        this.frame.style.transform = 'translateX(' + offset + 'px)';
                        this._offset = offset;
                    }
                    if (this._width !== windowWidth) {
                        this.frame.style.width = windowWidth + 'px';
                        this._width = windowWidth;
                    }
                }
            }
        };

        S.prototype.resizeFullPage = function (e) {
            if (this.exists()) {
                var clientHeight = window.innerHeight,
                    offsetTop = 0,
                    offsetBottom = 0,
                    i;
                if (window.parent !== window) {
                    /**
                     * Divi auto adjusting its iframe and we end up in a forever resizing loop. Let's maximize the slider height to the screen height,
                     * when we detect that our frame is inside and outer frame.
                     * @type {number}
                     */
                    clientHeight = Math.min(clientHeight, window.screen.height);
                }

                for (i = 0; i < this.verticalOffsetTop.length; i++) {
                    offsetTop -= this.verticalOffsetTop[i].offsetHeight;
                }

                for (i = 0; i < this.verticalOffsetBottom.length; i++) {
                    offsetBottom -= this.verticalOffsetBottom[i].offsetHeight;
                }
                this.frameContent.postMessage({
                    key: "fullpage",
                    height: clientHeight,
                    offsetTop: offsetTop,
                    offsetBottom: offsetBottom
                }, this.frameOrigin);
            }
        };

        S.prototype.reset = function () {

            if (this.resizeForceFullWidthCallback) {
                window.removeEventListener('resize', this.resizeForceFullWidthCallback);
                delete this.resizeForceFullWidthCallback;
            }

            if (this.resizeFullPageCallback) {
                window.removeEventListener('resize', this.resizeFullPageCallback);
                delete this.resizeFullPageCallback;
            }

            if (this.observer) {
                this.observer.disconnect();
                delete this.observer;
            }

            this.frame.parentNode.style.margin = '0px';
            this.frame.style.height = 'auto';
            this.opacity = 1;
            this.frame.style.transform = 'none';
            this.frame.style.width = '100%';
        };

        window.n2SSIframeLoader = function (iframe) {
            var frameObject = new S(iframe, frames.length);
            frames.push(frameObject);

            return frameObject;
        }
    })();
}