import { formatCompactNumber, formatMonth, formatNumber } from "./format.js";
import { localText, node, table } from "./module-ui.js";

/*
 * Lightweight charts drawn with SVG and CSS. Every value comes from the API;
 * empty data shows an explicit "no records" message instead of an empty axis.
 * Each chart has a visually hidden table with the same numbers for screen
 * readers.
 */

const SVG_NS = "http://www.w3.org/2000/svg";

function svgElement(tag, attributes = {}) {
    const element = document.createElementNS(SVG_NS, tag);
    for (const [key, value] of Object.entries(attributes)) element.setAttribute(key, String(value));
    return element;
}

/** "2026-03" → "Mar 26" (axis) or "March 2026" / "Maarso 2026" (long), in the current language. */
export function monthLabel(month, long = false) {
    const match = /^(\d{4})-(\d{2})$/.exec(String(month ?? ""));
    if (!match) return String(month ?? "");
    const date = new Date(Number(match[1]), Number(match[2]) - 1, 1);
    if (long) return formatMonth(date, { long: true });
    const short = formatMonth(date, { year: false });
    return `${short} ${match[1].slice(2)}`;
}

function niceMaximum(value) {
    if (value <= 4) return 4;
    const magnitude = 10 ** Math.floor(Math.log10(value));
    const steps = [1, 2, 2.5, 5, 10];
    for (const step of steps) {
        if (step * magnitude >= value) return step * magnitude;
    }
    return 10 * magnitude;
}

function accessibleTable(headers, rows) {
    const wrapper = table(headers, rows, localText("No data.", "Xog ma jirto."));
    wrapper.classList.add("sr-only");
    return wrapper;
}

function legend(series) {
    const list = node("ul", "chart-legend");
    for (const entry of series) {
        const item = node("li");
        item.append(node("span", `chart-swatch ${entry.tone}`), document.createTextNode(entry.label));
        list.append(item);
    }
    return list;
}

// Below this width a chart keeps it and its box scrolls sideways (phones).
const CHART_MIN_WIDTH = 440;
// Width of the first drawing, used until the chart is on the page (and by
// code that reads a chart before attaching it).
const CHART_FALLBACK_WIDTH = 640;

/** Width available inside the box, in whole CSS pixels (rounded down so the chart never overflows by a fraction). */
function contentWidth(element) {
    const style = getComputedStyle(element);
    const edges = ["paddingLeft", "paddingRight", "borderLeftWidth", "borderRightWidth"]
        .reduce((sum, property) => sum + (parseFloat(style[property]) || 0), 0);
    return Math.floor(element.getBoundingClientRect().width - edges);
}

/*
 * The scroll box of a monthly chart: <chart-frame class="chart-scroll">.
 * The chart must be drawn at the box's real width (1 SVG unit = 1 CSS pixel),
 * which is only known once the box is on the page. connectedCallback runs
 * synchronously when the box is inserted, so the chart is redrawn at the right
 * width straight away, without waiting for a rendering frame. It is checked
 * once more after the current task, in case content added in the same task
 * (other cards, the page scroll bar) changed the width. After that a
 * ResizeObserver redraws it when the box changes size, including a box that
 * was hidden and becomes visible. The observer stops when the box leaves the
 * page, and the chart is only redrawn when its whole-pixel width changes.
 */
class ChartFrame extends HTMLElement {
    constructor() {
        super();
        this.drawAt = null;
        this.drawnWidth = CHART_FALLBACK_WIDTH;
        this.observer = null;
    }

    connectedCallback() {
        this.fit();
        queueMicrotask(() => this.fit());
        if (!this.observer && typeof ResizeObserver === "function") this.observer = new ResizeObserver(() => this.fit());
        this.observer?.observe(this);
    }

    disconnectedCallback() {
        this.observer?.disconnect();
    }

    fit() {
        if (!this.isConnected || typeof this.drawAt !== "function") return;
        const available = contentWidth(this);
        // A hidden box (display: none) has no width: keep the current drawing until it is shown.
        if (available <= 0) return;
        const width = Math.max(CHART_MIN_WIDTH, available);
        if (width === this.drawnWidth) return;
        this.drawnWidth = width;
        this.drawAt(width);
    }
}

if (typeof customElements !== "undefined" && !customElements.get("chart-frame")) customElements.define("chart-frame", ChartFrame);

/** A chart scroll box that calls drawAt(width) whenever the chart needs drawing at a new width. */
function chartFrame(drawAt) {
    if (typeof customElements !== "undefined" && customElements.get("chart-frame") === ChartFrame) {
        const frame = document.createElement("chart-frame");
        frame.className = "chart-scroll";
        frame.drawAt = drawAt;
        return frame;
    }
    // Without custom elements, a ResizeObserver alone redraws the chart.
    const box = node("div", "chart-scroll");
    let drawnWidth = CHART_FALLBACK_WIDTH;
    if (typeof ResizeObserver === "function") {
        new ResizeObserver(() => {
            const available = contentWidth(box);
            if (available <= 0) return;
            const width = Math.max(CHART_MIN_WIDTH, available);
            if (width === drawnWidth) return;
            drawnWidth = width;
            drawAt(width);
        }).observe(box);
    }
    return box;
}

/**
 * Grouped monthly bar chart.
 * rows: [{ month: "2026-01", <key>: number, … }]
 * series: [{ key, label, tone }] where tone is a CSS class (tone-emerald …).
 * The whole period the API returned is kept (months without records show a
 * zero marker); `ranges` adds a view switch that only filters those rows.
 */
export function monthlyBarChart(rows, series, { caption, ranges = [] } = {}) {
    const figure = node("figure", "chart chart-monthly");
    const all = Array.isArray(rows) ? rows : [];
    if (caption) figure.append(node("figcaption", "chart-caption", caption));
    const body = node("div", "chart-body");
    const options = ranges.filter((months) => months < all.length);
    let active = all.length;
    const draw = () => {
        body.replaceChildren(drawMonthly(all.slice(-active), series));
    };
    if (options.length) {
        const switcher = node("div", "chart-period");
        switcher.setAttribute("role", "group");
        switcher.setAttribute("aria-label", localText("Period shown", "Muddada la muujiyey"));
        for (const months of [...options, all.length]) {
            const choice = node("button", "chart-period-button", months === all.length
                ? localText(`All ${months} months`, `Dhammaan ${months} bilood`)
                : localText(`Last ${months} months`, `${months}-dii bil ee u dambeeyey`));
            choice.type = "button";
            choice.setAttribute("aria-pressed", String(months === active));
            choice.addEventListener("click", () => {
                active = months;
                switcher.querySelectorAll("button").forEach((button) => button.setAttribute("aria-pressed", String(button === choice)));
                draw();
            });
            switcher.append(choice);
        }
        figure.append(switcher);
    }
    draw();
    figure.append(body);
    return figure;
}

function drawMonthly(data, series) {
    const fragment = document.createDocumentFragment();
    const valueOf = (row, entry) => Number(row[entry.key]) || 0;
    const total = data.reduce((sum, row) => sum + series.reduce((inner, entry) => inner + valueOf(row, entry), 0), 0);
    if (data.length === 0 || total === 0) {
        fragment.append(node("p", "chart-empty", localText(
            "No records were created in this period.",
            "Muddadan wax diiwaan ah lama abuurin."
        )));
        return fragment;
    }
    const peak = Math.max(...data.flatMap((row) => series.map((entry) => valueOf(row, entry))));
    const max = niceMaximum(peak);
    const tooltip = node("div", "chart-tooltip");
    tooltip.hidden = true;
    tooltip.setAttribute("aria-hidden", "true");
    // Drawn at the real pixel width of its container (1 unit = 1 CSS pixel), so
    // labels stay the same size on phones and on wide screens.
    const build = (width) => {
    const height = 220;
    const padLeft = 40;
    const padBottom = 30;
    const padTop = 20;
    const plotWidth = width - padLeft - 8;
    const plotHeight = height - padBottom - padTop;
    const svg = svgElement("svg", { viewBox: `0 0 ${width} ${height}`, width, height, class: "chart-svg", role: "group", focusable: "false" });
    svg.setAttribute("aria-label", localText("Monthly chart. Use Tab to read each month.", "Shaxda bilaha. Riix Tab si aad u akhrido bil kasta."));
    // Whole-number ticks: 4 or 5 steps when the maximum divides evenly (25 -> 0, 5 ... 25).
    const steps = max <= 4 ? max : [4, 5, 2].find((count) => max % count === 0) ?? 1;
    for (let i = 0; i <= steps; i += 1) {
        const value = (max / steps) * i;
        const y = padTop + plotHeight - (plotHeight * i) / steps;
        svg.append(svgElement("line", { x1: padLeft, x2: width - 8, y1: y, y2: y, class: i === 0 ? "chart-grid chart-baseline" : "chart-grid" }));
        const label = svgElement("text", { x: padLeft - 6, y: y + 4, class: "chart-axis", "text-anchor": "end" });
        label.textContent = formatCompactNumber(Math.round(value));
        svg.append(label);
    }
    const groupWidth = plotWidth / data.length;
    const barWidth = Math.max(3, Math.min(26, (groupWidth * 0.62) / series.length));
    const showValues = data.length <= 12;
    data.forEach((row, index) => {
        const groupStart = padLeft + groupWidth * index + (groupWidth - barWidth * series.length) / 2;
        const parts = series.map((entry) => `${entry.label}: ${formatNumber(valueOf(row, entry))}`);
        const description = `${monthLabel(row.month, true)} — ${parts.join(", ")}`;
        const group = svgElement("g", { class: "chart-month", tabindex: "0", role: "img" });
        group.setAttribute("aria-label", description);
        // Transparent hit area so hovering anywhere in the month column shows the values.
        group.append(svgElement("rect", { x: padLeft + groupWidth * index, y: padTop, width: groupWidth, height: plotHeight, class: "chart-hit" }));
        series.forEach((entry, seriesIndex) => {
            const value = valueOf(row, entry);
            const x = groupStart + barWidth * seriesIndex;
            if (value === 0) {
                group.append(svgElement("rect", { x, y: padTop + plotHeight - 2, width: Math.max(1, barWidth - 2), height: 2, rx: 1, class: "chart-zero" }));
                return;
            }
            const barHeight = Math.max(3, (plotHeight * value) / max);
            group.append(svgElement("rect", { x, y: padTop + plotHeight - barHeight, width: Math.max(1, barWidth - 2), height: barHeight, rx: 3, class: `chart-bar ${entry.tone}` }));
            if (showValues && series.length <= 2) {
                const label = svgElement("text", { x: x + (barWidth - 2) / 2, y: padTop + plotHeight - barHeight - 4, class: "chart-value", "text-anchor": "middle" });
                label.textContent = formatCompactNumber(value);
                group.append(label);
            }
        });
        // Every month when there is room (about 44px each), otherwise every other one.
        const showLabel = groupWidth >= 44 || index % 2 === (data.length - 1) % 2;
        if (showLabel) {
            const label = svgElement("text", { x: padLeft + groupWidth * index + groupWidth / 2, y: height - 8, class: "chart-axis", "text-anchor": "middle" });
            label.textContent = monthLabel(row.month);
            group.append(label);
        }
        const show = () => {
            tooltip.replaceChildren(node("strong", "", monthLabel(row.month, true)), ...series.map((entry) => {
                const line = node("span", "chart-tooltip-line");
                line.append(node("span", `chart-swatch ${entry.tone}`), document.createTextNode(`${entry.label}: ${formatNumber(valueOf(row, entry))}`));
                return line;
            }));
            tooltip.hidden = false;
            tooltip.style.left = `${((padLeft + groupWidth * index + groupWidth / 2) / width) * 100}%`;
        };
        group.addEventListener("mouseenter", show);
        group.addEventListener("focus", show);
        group.addEventListener("mouseleave", () => { tooltip.hidden = true; });
        group.addEventListener("blur", () => { tooltip.hidden = true; });
        svg.append(group);
    });
    return svg;
    };
    let svg = build(CHART_FALLBACK_WIDTH);
    const scroll = chartFrame((width) => {
        const fresh = build(width);
        svg.replaceWith(fresh);
        svg = fresh;
    });
    scroll.append(svg, tooltip);
    fragment.append(scroll, legend(series), node("p", "chart-summary", monthlySummary(data, series, valueOf)), accessibleTable(
        [localText("Month", "Bil"), ...series.map((entry) => entry.label)],
        data.map((row) => [monthLabel(row.month, true), ...series.map((entry) => formatNumber(valueOf(row, entry)))])
    ));
    return fragment;
}

/** One-sentence text equivalent: totals per series, busiest month and how many months had none. */
function monthlySummary(data, series, valueOf) {
    const totals = series.map((entry) => `${formatNumber(data.reduce((sum, row) => sum + valueOf(row, entry), 0))} ${entry.label.toLocaleLowerCase()}`);
    const monthTotals = data.map((row) => series.reduce((sum, entry) => sum + valueOf(row, entry), 0));
    const busiest = monthTotals.indexOf(Math.max(...monthTotals));
    const quiet = monthTotals.filter((value) => value === 0).length;
    const period = `${monthLabel(data[0].month, true)} – ${monthLabel(data[data.length - 1].month, true)}`;
    return localText(
        `${period}: ${totals.join(", ")}. Busiest month: ${monthLabel(data[busiest].month, true)}.${quiet ? ` ${quiet} of ${data.length} months had no records.` : ""}`,
        `${period}: ${totals.join(", ")}. Bisha ugu mashquulka badan: ${monthLabel(data[busiest].month, true)}.${quiet ? ` ${quiet} ka mid ah ${data.length} bilood wax diiwaan ah ma lahayn.` : ""}`
    );
}

/**
 * Horizontal distribution bars.
 * entries: [{ label, value, tone }]; shows share of the total beside each bar.
 */
export function distributionChart(entries, { caption, emptyText } = {}) {
    const figure = node("figure", "chart chart-distribution");
    if (caption) figure.append(node("figcaption", "chart-caption", caption));
    const total = entries.reduce((sum, entry) => sum + (Number(entry.value) || 0), 0);
    if (total === 0) {
        figure.append(node("p", "chart-empty", emptyText ?? localText("No records yet.", "Weli diiwaan ma jiro.")));
        return figure;
    }
    const list = node("div", "bar-chart");
    list.setAttribute("aria-hidden", "true");
    for (const entry of entries) {
        const value = Number(entry.value) || 0;
        const row = node("div", "bar-chart-row");
        const track = node("div", "bar-chart-track");
        const fill = node("div", `bar-chart-fill ${entry.tone ?? ""}`);
        fill.style.width = `${value > 0 ? Math.max(2, (value / total) * 100) : 0}%`;
        track.append(fill);
        const share = Math.round((value / total) * 100);
        row.append(node("span", "bar-chart-label", entry.label), track, node("strong", "bar-chart-value", `${formatNumber(value)} · ${formatNumber(share)}%`));
        list.append(row);
    }
    figure.append(list, accessibleTable(
        [localText("Category", "Qayb"), localText("Total", "Wadar")],
        entries.map((entry) => [entry.label, formatNumber(Number(entry.value) || 0)])
    ));
    return figure;
}
