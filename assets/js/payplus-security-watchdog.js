/**
 * PayPlus checkout watchdog.
 * Reports (once per page) card fields that sit outside the payment provider's iframe
 * and calls to blockchain RPC nodes - both typical of injected card skimmers.
 * Only field names and script hosts are sent, never anything the customer typed.
 */
(function () {
    'use strict';

    var cfg = window.payplusSecurityWatchdog;
    if (!cfg || !document.querySelectorAll || !window.FormData) {
        return;
    }

    var CARD_RE = /(card[\s_-]?num|cc[\s_-]?num|cardnumber|credit[\s_-]?card|\bcvv|\bcvc|\bcvn|cvv2|security[\s_-]?code|card[\s_-]?code|exp(iry|iration)?[\s_-]?(date|month|year|mm|yy)|cc[\s_-]?exp|cc[\s_-]?csc)/i;
    var AUTOCOMPLETE_RE = /^cc-(number|csc|exp|exp-month|exp-year)$/i;
    // Gift card / coupon / loyalty fields legitimately ask for a "card number".
    var NOT_PAYMENT_RE = /gift|coupon|voucher|loyalty|member|club|promo|points|wallet|pwgc|redeem/i;
    var sent = {};
    var stopAt = Date.now() + 120000;
    var timer = null;

    function hostOf(url) {
        try {
            return new URL(url, window.location.href).host;
        } catch (e) {
            return '';
        }
    }

    function externalScripts() {
        var hosts = {};
        var add = function (url) {
            var host = hostOf(url);
            if (host && host !== window.location.host) {
                hosts[host] = true;
            }
        };
        Array.prototype.forEach.call(document.querySelectorAll('script[src]'), function (s) {
            add(s.src);
        });
        if (window.performance && performance.getEntriesByType) {
            performance.getEntriesByType('resource').forEach(function (entry) {
                if (entry.initiatorType === 'script') {
                    add(entry.name);
                }
            });
        }
        return Object.keys(hosts).slice(0, 20);
    }

    function report(type, items) {
        if (sent[type] || !items.length) {
            return;
        }
        sent[type] = true;
        var body = new FormData();
        body.append('action', 'payplus_security_report');
        body.append('nonce', cfg.nonce);
        body.append('type', type);
        body.append('items', items.slice(0, 10).join(','));
        body.append('scripts', externalScripts().join(','));
        body.append('page', window.location.href.indexOf('order-pay') !== -1 ? 'order_pay' : 'checkout');
        if (navigator.sendBeacon && navigator.sendBeacon(cfg.ajaxUrl, body)) {
            return;
        }
        if (window.fetch) {
            fetch(cfg.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin', keepalive: true }).catch(function () {});
        }
    }

    /** Payment method that owns the element: a gateway id, or null when it is not inside any payment method. */
    function paymentMethodOf(el) {
        var box = el.closest('[class*="payment_method_"]');
        if (box) {
            var m = String(box.className).match(/payment_method_([A-Za-z0-9_-]+)/);
            if (m) {
                return m[1];
            }
        }
        var option = el.closest('.wc-block-components-radio-control-accordion-option');
        if (option) {
            var radio = option.querySelector('input[type="radio"]');
            if (radio) {
                return radio.value || '';
            }
        }
        return null;
    }

    function isVisible(el) {
        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    }

    function checkCardFields() {
        var items = [];
        Array.prototype.forEach.call(document.querySelectorAll('input, select'), function (el) {
            if (el.type === 'hidden' || el.type === 'radio' || el.type === 'checkbox' || !isVisible(el)) {
                return;
            }
            var label = [el.name, el.id, el.getAttribute('placeholder'), el.getAttribute('aria-label')].join(' ');
            var auto = el.getAttribute('autocomplete') || '';
            if (!CARD_RE.test(label) && !AUTOCOMPLETE_RE.test(auto)) {
                return;
            }
            if (NOT_PAYMENT_RE.test(label + ' ' + (el.className || '')) && !AUTOCOMPLETE_RE.test(auto)) {
                return;
            }
            var method = paymentMethodOf(el);
            // Another gateway's own card form (e.g. WooCommerce's standard credit card form) is expected.
            if (method && method.indexOf('payplus') !== 0) {
                return;
            }
            var name = (el.id ? '#' + el.id : '') || (el.name ? 'name:' + el.name : '') || (auto ? 'autocomplete:' + auto : el.tagName.toLowerCase());
            items.push(name + ' in:' + (method || 'page'));
        });
        if (items.length) {
            report('card_fields', items);
        }
    }

    function checkRpc(names) {
        var hits = [];
        names.forEach(function (url) {
            var host = hostOf(url).toLowerCase();
            if (!host) {
                return;
            }
            (cfg.rpcHosts || []).forEach(function (rpc) {
                if (host.indexOf(rpc) !== -1 && hits.indexOf(host) === -1) {
                    hits.push(host);
                }
            });
        });
        if (hits.length) {
            report('blockchain_rpc', hits);
        }
    }

    function runChecks() {
        timer = null;
        try {
            checkCardFields();
        } catch (e) {}
    }

    function schedule() {
        if (!timer && Date.now() < stopAt && !sent.card_fields) {
            timer = setTimeout(runChecks, 600);
        }
    }

    if (window.performance && performance.getEntriesByType) {
        checkRpc(performance.getEntriesByType('resource').map(function (e) { return e.name; }));
    }
    if (window.PerformanceObserver) {
        try {
            new PerformanceObserver(function (list) {
                checkRpc(list.getEntries().map(function (e) { return e.name; }));
            }).observe({ type: 'resource', buffered: true });
        } catch (e) {}
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', schedule);
    } else {
        schedule();
    }
    window.addEventListener('load', schedule);
    if (window.MutationObserver) {
        var observer = new MutationObserver(function () {
            if (Date.now() > stopAt || sent.card_fields) {
                observer.disconnect();
                return;
            }
            schedule();
        });
        observer.observe(document.documentElement, { childList: true, subtree: true });
    }
    document.addEventListener('click', function (e) {
        var t = e.target;
        if (t && t.closest && t.closest('#place_order, .wc-block-components-checkout-place-order-button')) {
            runChecks();
        }
    }, true);
})();
