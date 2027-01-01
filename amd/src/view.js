// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * The visible window onto a drawing: zoom, panning, navigator and full screen.
 *
 * A drawing can be larger than the screen. Rather than shrinking it until lines are too small to draw precisely,
 * it is shown in a scrollable window that can be moved without drawing: with the Move view button, by holding
 * Space or the middle mouse button while dragging, or with two fingers on a touch screen (which also pinches to
 * zoom). A navigator in the corner shows which part is visible and jumps there on click. Zoom changes the
 * rendered size of the vector drawing, so lines stay sharp at every level.
 *
 * The space for the drawing changes without a window resize when the quiz navigation drawer (or any other
 * Boost drawer) opens or closes. A ResizeObserver follows the widget's width: an automatically fitted view
 * fits again, a zoom the student chose is kept and only the navigator is updated.
 *
 * @module     qtype_sketch/view
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as drafts from 'qtype_sketch/drafts';

/** @type {number[]} Zoom steps of the buttons. */
const STEPS = [0.25, 0.5, 0.75, 1, 1.25, 1.5, 2, 2.5, 3];

/** @type {number} Smallest zoom. */
const MIN = 0.25;

/** @type {number} Largest zoom. */
const MAX = 3;

/** @type {number} Below this, the first view uses the window at 100 % instead of shrinking the drawing. */
const FIT_LIMIT = 0.75;

/** @type {number} Width changes below this (px) are scrollbars appearing, not layout changes. */
const MIN_WIDTH_CHANGE = 24;

/**
 * Sets up the view of one widget.
 *
 * @param {HTMLElement} root The widget.
 * @param {SVGSVGElement} svg
 * @param {number} width Drawing width.
 * @param {number} height Drawing height.
 * @param {Object} [opts]
 * @param {Function} [opts.onGesture] Called when a two-finger gesture starts, so a started stroke can be cancelled.
 * @returns {{zoom: function(number): void, refresh: function(): void}}
 */
export const setup = (root, svg, width, height, opts = {}) => {
    const viewport = root.querySelector('[data-region="viewport"]');
    const labels = root.querySelectorAll('[data-region="zoomvalue"], [data-region="zoomlabel"]');
    const navigator = root.querySelector('[data-region="navigator"]');
    const navthumb = root.querySelector('[data-region="navthumb"]');
    const navview = root.querySelector('[data-region="navview"]');
    const panButtons = root.querySelectorAll('[data-action="pan"]');
    let zoom = 1;
    // How the zoom was chosen: auto (first view), fit (Fit button) or manual. Width changes re-apply auto and fit,
    // and keep a manual zoom.
    let mode = 'auto';

    /**
     * Updates the navigator rectangle and whether it is shown.
     */
    const updateNavigator = () => {
        if (!navigator) {
            return;
        }
        const overflow = viewport.scrollWidth > viewport.clientWidth + 2 || viewport.scrollHeight > viewport.clientHeight + 2;
        navigator.hidden = !overflow;
        if (!overflow) {
            return;
        }
        const scaleX = navigator.clientWidth / viewport.scrollWidth;
        const scaleY = navigator.clientHeight / viewport.scrollHeight;
        navview.style.left = `${viewport.scrollLeft * scaleX}px`;
        navview.style.top = `${viewport.scrollTop * scaleY}px`;
        navview.style.width = `${Math.min(navigator.clientWidth, viewport.clientWidth * scaleX)}px`;
        navview.style.height = `${Math.min(navigator.clientHeight, viewport.clientHeight * scaleY)}px`;
    };

    /**
     * Sets the zoom, keeping the drawing point under (clientX, clientY) in place.
     *
     * @param {number} value
     * @param {number} [clientX]
     * @param {number} [clientY]
     */
    const apply = (value, clientX, clientY) => {
        const box = viewport.getBoundingClientRect();
        const ox = (clientX ?? box.left + box.width / 2) - box.left;
        const oy = (clientY ?? box.top + box.height / 2) - box.top;
        const px = (viewport.scrollLeft + ox) / zoom;
        const py = (viewport.scrollTop + oy) / zoom;
        zoom = Math.min(MAX, Math.max(MIN, value));
        svg.style.width = `${Math.round(width * zoom)}px`;
        svg.style.height = `${Math.round(height * zoom)}px`;
        viewport.scrollLeft = px * zoom - ox;
        viewport.scrollTop = py * zoom - oy;
        labels.forEach((el) => {
            el.textContent = `${Math.round(zoom * 100)}%`;
        });
        updateNavigator();
    };

    const manual = (value, clientX, clientY) => {
        mode = 'manual';
        apply(value, clientX, clientY);
    };

    const step = (dir) => {
        const next = dir > 0 ? STEPS.find((s) => s > zoom + 0.001) : [...STEPS].reverse().find((s) => s < zoom - 0.001);
        manual(next ?? zoom);
    };

    /**
     * Zoom at which the whole drawing fits the window.
     *
     * The window takes its height from the drawing up to a maximum, so the maximum is what limits the height.
     *
     * @param {boolean} [widthOnly] Fit the width only.
     * @returns {number}
     */
    const fitScale = (widthOnly = false) => {
        const byWidth = (viewport.clientWidth - 4) / width;
        if (widthOnly) {
            return byWidth;
        }
        const maxHeight = parseFloat(window.getComputedStyle(viewport).maxHeight) || viewport.clientHeight;
        return Math.min(byWidth, (maxHeight - 4) / height);
    };

    /**
     * Copies the drawing into the navigator, with ids renamed so they stay unique on the page.
     */
    let thumbTimer = null;
    const refresh = () => {
        if (!navthumb) {
            return;
        }
        window.clearTimeout(thumbTimer);
        thumbTimer = window.setTimeout(() => {
            const copy = svg.cloneNode(true);
            copy.removeAttribute('style');
            copy.removeAttribute('class');
            copy.setAttribute('aria-hidden', 'true');
            copy.setAttribute('width', '100%');
            copy.setAttribute('height', '100%');
            copy.querySelectorAll('[id]').forEach((el) => {
                el.id = `${el.id}-nav`;
            });
            copy.querySelectorAll('[mask], [fill^="url("]').forEach((el) => {
                ['mask', 'fill'].forEach((attr) => {
                    const value = el.getAttribute(attr);
                    if (value && value.startsWith('url(#')) {
                        el.setAttribute(attr, value.replace(/\)$/, '-nav)'));
                    }
                });
            });
            navthumb.replaceChildren(copy);
        }, 300);
    };

    // Panning with the Move view button, Space or the middle mouse button. Registered in the capture phase,
    // so a pan never reaches the drawing tools underneath.
    let spaceDown = false;
    let drag = null;
    const isPanMode = () => root.classList.contains('qtype-sketch--pan') || spaceDown;
    viewport.addEventListener('pointerdown', (e) => {
        if (e.pointerType === 'touch' || !(isPanMode() || e.button === 1)) {
            return;
        }
        e.preventDefault();
        e.stopPropagation();
        drag = {id: e.pointerId, x: e.clientX, y: e.clientY, left: viewport.scrollLeft, top: viewport.scrollTop};
        viewport.setPointerCapture(e.pointerId);
        root.classList.add('qtype-sketch--dragging');
    }, true);
    viewport.addEventListener('pointermove', (e) => {
        if (drag && e.pointerId === drag.id) {
            e.stopPropagation();
            viewport.scrollLeft = drag.left - (e.clientX - drag.x);
            viewport.scrollTop = drag.top - (e.clientY - drag.y);
        }
    }, true);
    const endDrag = (e) => {
        if (drag && e.pointerId === drag.id) {
            e.stopPropagation();
            drag = null;
            root.classList.remove('qtype-sketch--dragging');
        }
    };
    viewport.addEventListener('pointerup', endDrag, true);
    viewport.addEventListener('pointercancel', endDrag, true);

    // Two fingers: move and pinch. The first finger may already have started a stroke; it is cancelled.
    const touches = new Map();
    let gesture = null;
    const midpoint = () => {
        const [a, b] = [...touches.values()];
        return {x: (a.x + b.x) / 2, y: (a.y + b.y) / 2, d: Math.hypot(a.x - b.x, a.y - b.y) || 1};
    };
    viewport.addEventListener('pointerdown', (e) => {
        if (e.pointerType !== 'touch') {
            return;
        }
        if (e.isPrimary) {
            // No other finger is on the screen. One that was lifted outside may still be in the list.
            touches.clear();
            gesture = null;
        }
        touches.set(e.pointerId, {x: e.clientX, y: e.clientY});
        if (touches.size === 2) {
            opts.onGesture?.();
            const m = midpoint();
            gesture = {x: m.x, y: m.y, d: m.d, zoom, left: viewport.scrollLeft, top: viewport.scrollTop};
            e.stopPropagation();
        }
    }, true);
    viewport.addEventListener('pointermove', (e) => {
        if (!touches.has(e.pointerId)) {
            return;
        }
        touches.set(e.pointerId, {x: e.clientX, y: e.clientY});
        if (gesture && touches.size === 2) {
            e.stopPropagation();
            const m = midpoint();
            const target = gesture.zoom * m.d / gesture.d;
            if (Math.abs(target - zoom) > 0.01) {
                manual(target, m.x, m.y);
            }
            viewport.scrollLeft -= m.x - gesture.x;
            viewport.scrollTop -= m.y - gesture.y;
            gesture.x = m.x;
            gesture.y = m.y;
        }
    }, true);
    const endTouch = (e) => {
        if (!touches.has(e.pointerId)) {
            return;
        }
        touches.delete(e.pointerId);
        if (gesture) {
            e.stopPropagation();
            if (touches.size === 0) {
                gesture = null;
            }
        }
    };
    viewport.addEventListener('pointerup', endTouch, true);
    viewport.addEventListener('pointercancel', endTouch, true);

    // Ctrl or Cmd and the wheel (and trackpad pinch, which browsers report the same way) zoom around the pointer.
    viewport.addEventListener('wheel', (e) => {
        if (!e.ctrlKey && !e.metaKey) {
            return;
        }
        e.preventDefault();
        manual(zoom * Math.exp(-e.deltaY * 0.0015), e.clientX, e.clientY);
    }, {passive: false});

    root.addEventListener('keydown', (e) => {
        if (e.code === 'Space' && !e.target.closest('input, textarea, select, button')) {
            // Also while the key is held down, else the page scrolls away.
            e.preventDefault();
            spaceDown = true;
            root.classList.add('qtype-sketch--panning');
        }
    });
    root.addEventListener('keyup', (e) => {
        if (e.code === 'Space') {
            spaceDown = false;
            root.classList.remove('qtype-sketch--panning');
        }
    });

    // The key may be lifted in another window.
    window.addEventListener('blur', () => {
        spaceDown = false;
        root.classList.remove('qtype-sketch--panning');
    });

    // The navigator: click or drag to jump.
    if (navigator) {
        const jump = (e) => {
            const box = navigator.getBoundingClientRect();
            const fx = (e.clientX - box.left) / box.width;
            const fy = (e.clientY - box.top) / box.height;
            viewport.scrollLeft = fx * viewport.scrollWidth - viewport.clientWidth / 2;
            viewport.scrollTop = fy * viewport.scrollHeight - viewport.clientHeight / 2;
        };
        navigator.addEventListener('pointerdown', (e) => {
            e.preventDefault();
            navigator.setPointerCapture(e.pointerId);
            jump(e);
            const move = (ev) => jump(ev);
            const up = () => {
                navigator.removeEventListener('pointermove', move);
                navigator.removeEventListener('pointerup', up);
            };
            navigator.addEventListener('pointermove', move);
            navigator.addEventListener('pointerup', up);
        });
        navigator.style.aspectRatio = `${width} / ${height}`;
    }
    viewport.addEventListener('scroll', updateNavigator, {passive: true});
    window.addEventListener('resize', updateNavigator);

    root.addEventListener('click', (e) => {
        const button = e.target.closest('[data-action]');
        if (!button || !root.contains(button)) {
            return;
        }
        switch (button.dataset.action) {
            case 'zoomin':
                step(1);
                break;
            case 'zoomout':
                step(-1);
                break;
            case 'zoomreset':
                manual(1);
                break;
            case 'zoomfit':
                mode = 'fit';
                apply(fitScale());
                break;
            case 'pan': {
                const on = button.getAttribute('aria-pressed') !== 'true';
                setPan(on);
                break;
            }
            case 'fullscreen':
                if (document.fullscreenElement === root) {
                    document.exitFullscreen();
                } else if (root.requestFullscreen) {
                    root.requestFullscreen().catch(() => root.classList.toggle('qtype-sketch--expanded'));
                } else {
                    root.classList.toggle('qtype-sketch--expanded');
                }
                break;
        }
    });

    /**
     * Turns the Move view mode on or off.
     *
     * @param {boolean} on
     */
    const setPan = (on) => {
        root.classList.toggle('qtype-sketch--pan', on);
        panButtons.forEach((b) => b.setAttribute('aria-pressed', on ? 'true' : 'false'));
    };
    // Choosing a drawing tool ends Move view.
    root.addEventListener('qtype-sketch:tool', () => setPan(false));

    document.addEventListener('fullscreenchange', () => {
        const on = document.fullscreenElement === root;
        root.classList.toggle('qtype-sketch--fullscreen', on);
        root.querySelectorAll('[data-action="fullscreen"]').forEach((b) => b.setAttribute('aria-pressed', on ? 'true' : 'false'));
        window.requestAnimationFrame(() => apply(on ? fitScale() : 1));
    });

    // Automatic zoom: shrink a little to show everything, but never below 75 %, where drawing becomes imprecise;
    // smaller spaces get the window at 100 % with the navigator instead.
    const autoZoom = () => {
        const fit = fitScale();
        const box = viewport.getBoundingClientRect();
        apply(fit < 1 && fit >= FIT_LIMIT ? fit : 1, box.left, box.top);
    };
    autoZoom();

    // Follow width changes of the page area, such as the quiz navigation drawer opening or closing.
    // The widget's outer width is watched, not the window's: zooming changes the window's height and scrollbars,
    // and reacting to those would feed back into the zoom. Changes smaller than a scrollbar are ignored too, so a
    // page scrollbar that appears because the drawing grew cannot start a loop.
    if (window.ResizeObserver) {
        let lastWidth = root.getBoundingClientRect().width;
        let settle = null;
        new window.ResizeObserver(() => {
            // Drawers slide in over a few hundred milliseconds: act once the width has settled.
            window.clearTimeout(settle);
            settle = window.setTimeout(() => {
                const width = root.getBoundingClientRect().width;
                if (Math.abs(width - lastWidth) < MIN_WIDTH_CHANGE || document.fullscreenElement === root) {
                    updateNavigator();
                    return;
                }
                lastWidth = width;
                if (mode === 'auto') {
                    autoZoom();
                } else if (mode === 'fit') {
                    apply(fitScale());
                } else {
                    updateNavigator();
                }
            }, 150);
        }).observe(root);
    }
    refresh();
    return {zoom: apply, refresh};
};

/**
 * Starts the view on its own, for read-only drawings.
 *
 * @param {string} selector The widget.
 */
export const init = (selector) => {
    const root = document.querySelector(selector);
    if (!root || root.dataset.initialised) {
        return;
    }
    root.dataset.initialised = '1';
    setup(root, root.querySelector('[data-region="viewport"] svg'), Number(root.dataset.width), Number(root.dataset.height));
    // The question can no longer be answered, so a copy of the drawing in the browser has no use.
    const {draftkey} = JSON.parse(root.dataset.config || '{}');
    if (draftkey) {
        drafts.remove(draftkey);
    }
};
