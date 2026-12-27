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
 * Geometry for freehand input: path simplification, pressure outlines, shape recognition and snapping.
 *
 * All local, no libraries: Ramer-Douglas-Peucker keeps the shape of a stroke with a fraction of its points,
 * and the recogniser turns rough lines, boxes and circles into clean primitives when Auto-beautify is on.
 *
 * @module     qtype_sketch/geometry
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {n} from 'qtype_sketch/model';

/**
 * Distance from point p to segment ab.
 *
 * @param {Object} p
 * @param {Object} a
 * @param {Object} b
 * @returns {number}
 */
const segmentDistance = (p, a, b) => {
    const dx = b.x - a.x;
    const dy = b.y - a.y;
    const len = dx * dx + dy * dy;
    if (!len) {
        return Math.hypot(p.x - a.x, p.y - a.y);
    }
    const t = Math.max(0, Math.min(1, ((p.x - a.x) * dx + (p.y - a.y) * dy) / len));
    return Math.hypot(p.x - (a.x + t * dx), p.y - (a.y + t * dy));
};

/**
 * Ramer-Douglas-Peucker simplification. Iterative, so long strokes cannot overflow the stack.
 *
 * @param {Array<{x:number,y:number,p:number}>} points
 * @param {number} epsilon Maximum deviation in px.
 * @returns {Array}
 */
export const simplify = (points, epsilon = 0.8) => {
    if (points.length < 3) {
        return points.slice();
    }
    const keep = new Uint8Array(points.length);
    keep[0] = keep[points.length - 1] = 1;
    const stack = [[0, points.length - 1]];
    while (stack.length) {
        const [first, last] = stack.pop();
        let max = 0;
        let index = -1;
        for (let i = first + 1; i < last; i++) {
            const d = segmentDistance(points[i], points[first], points[last]);
            if (d > max) {
                max = d;
                index = i;
            }
        }
        if (index > -1 && max > epsilon) {
            keep[index] = 1;
            stack.push([first, index], [index, last]);
        }
    }
    return points.filter((_, i) => keep[i]);
};

/**
 * Centre-line path through points, smoothed with quadratic curves between midpoints.
 *
 * @param {Array} points
 * @returns {string}
 */
export const linePath = (points) => {
    if (!points.length) {
        return '';
    }
    if (points.length === 1) {
        return `M${n(points[0].x)} ${n(points[0].y)}L${n(points[0].x + 0.1)} ${n(points[0].y)}`;
    }
    let d = `M${n(points[0].x)} ${n(points[0].y)}`;
    for (let i = 1; i < points.length - 1; i++) {
        const mx = (points[i].x + points[i + 1].x) / 2;
        const my = (points[i].y + points[i + 1].y) / 2;
        d += `Q${n(points[i].x)} ${n(points[i].y)} ${n(mx)} ${n(my)}`;
    }
    const last = points[points.length - 1];
    return d + `L${n(last.x)} ${n(last.y)}`;
};

/**
 * Filled outline of a stroke whose width follows the pen pressure, with round ends.
 *
 * @param {Array<{x:number,y:number,p:number}>} points
 * @param {number} width Width at pressure 0.5.
 * @returns {string} Closed path data.
 */
export const outline = (points, width) => {
    const radius = (p) => Math.max(0.6, width * (0.35 + 1.3 * Math.min(1, Math.max(0, p ?? 0.5))) / 2);
    if (points.length === 1) {
        const r = radius(points[0].p);
        const {x, y} = points[0];
        return `M${n(x - r)} ${n(y)}Q${n(x - r)} ${n(y - r)} ${n(x)} ${n(y - r)}Q${n(x + r)} ${n(y - r)} ${n(x + r)} ${n(y)}` +
            `Q${n(x + r)} ${n(y + r)} ${n(x)} ${n(y + r)}Q${n(x - r)} ${n(y + r)} ${n(x - r)} ${n(y)}Z`;
    }
    const left = [];
    const right = [];
    points.forEach((pt, i) => {
        const prev = points[Math.max(0, i - 1)];
        const next = points[Math.min(points.length - 1, i + 1)];
        let dx = next.x - prev.x;
        let dy = next.y - prev.y;
        const len = Math.hypot(dx, dy) || 1;
        dx /= len;
        dy /= len;
        const r = radius(pt.p);
        left.push({x: pt.x - dy * r, y: pt.y + dx * r});
        right.push({x: pt.x + dy * r, y: pt.y - dx * r});
    });
    const cap = (from, to, centre) => {
        // Half-circle cap approximated by a quadratic curve bulging away from the stroke.
        const mx = (from.x + to.x) / 2;
        const my = (from.y + to.y) / 2;
        const cx = centre.x + (centre.x - mx) * 1.2;
        const cy = centre.y + (centre.y - my) * 1.2;
        return `Q${n(cx)} ${n(cy)} ${n(to.x)} ${n(to.y)}`;
    };
    const first = points[0];
    const last = points[points.length - 1];
    let d = `M${n(left[0].x)} ${n(left[0].y)}`;
    for (let i = 1; i < left.length; i++) {
        d += `L${n(left[i].x)} ${n(left[i].y)}`;
    }
    d += cap(left[left.length - 1], right[right.length - 1], last);
    for (let i = right.length - 2; i >= 0; i--) {
        d += `L${n(right[i].x)} ${n(right[i].y)}`;
    }
    d += cap(right[0], left[0], first);
    return d + 'Z';
};

/**
 * Bounding box.
 *
 * @param {Array} points
 * @returns {{x:number,y:number,w:number,h:number}}
 */
const bounds = (points) => {
    // A long stroke has more points than a function may have arguments.
    const [x, y, right, bottom] = points.reduce(([l, t, r, b], p) => [Math.min(l, p.x), Math.min(t, p.y), Math.max(r, p.x),
        Math.max(b, p.y)], [Infinity, Infinity, -Infinity, -Infinity]);
    return {x, y, w: right - x, h: bottom - y};
};

/**
 * Recognises a rough line, rectangle or ellipse.
 *
 * @param {Array} points Raw points of one stroke.
 * @returns {Object|null} {k:'line',x1,y1,x2,y2} | {k:'rect',x,y,w,h} | {k:'ellipse',cx,cy,rx,ry}, or null.
 */
export const recognise = (points) => {
    if (points.length < 4) {
        return null;
    }
    const box = bounds(points);
    const size = Math.max(box.w, box.h);
    if (size < 20) {
        return null;
    }
    const start = points[0];
    const end = points[points.length - 1];
    const length = points.reduce((sum, p, i) => sum + (i ? Math.hypot(p.x - points[i - 1].x, p.y - points[i - 1].y) : 0), 0);
    const chord = Math.hypot(end.x - start.x, end.y - start.y);

    // Line: nearly as long as its chord and close to it everywhere.
    if (chord > 0 && length / chord < 1.08) {
        const deviation = points.reduce((max, p) => Math.max(max, segmentDistance(p, start, end)), 0);
        if (deviation < Math.max(4, chord * 0.04)) {
            return {k: 'line', x1: start.x, y1: start.y, x2: end.x, y2: end.y};
        }
    }

    // Closed shapes must end near their start.
    if (chord > size * 0.25) {
        return null;
    }
    const cx = box.x + box.w / 2;
    const cy = box.y + box.h / 2;
    const rx = box.w / 2;
    const ry = box.h / 2;
    if (rx < 8 || ry < 8) {
        return null;
    }

    // Ellipse: points stay near the ellipse through the bounding box.
    const ellipseError = points.reduce((sum, p) => sum + Math.abs(Math.hypot((p.x - cx) / rx, (p.y - cy) / ry) - 1), 0)
        / points.length;

    // Rectangle: points stay near the box edges.
    const rectError = points.reduce((sum, p) => sum + Math.min(Math.abs(p.x - box.x), Math.abs(p.x - box.x - box.w),
        Math.abs(p.y - box.y), Math.abs(p.y - box.y - box.h)), 0) / points.length / size;

    if (rectError < 0.06 && rectError * 2.2 < ellipseError) {
        return {k: 'rect', x: box.x, y: box.y, w: box.w, h: box.h};
    }
    if (ellipseError < 0.16) {
        return {k: 'ellipse', cx, cy, rx, ry};
    }
    return null;
};

/**
 * Snaps a value to the grid.
 *
 * @param {number} value
 * @param {number} grid
 * @returns {number}
 */
export const snap = (value, grid) => Math.round(value / grid) * grid;
