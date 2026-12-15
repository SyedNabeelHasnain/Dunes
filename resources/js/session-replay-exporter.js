/**
 * Dunes Discovery Tourism — Self-Hosted Session Replay HD MP4 Exporter
 * Captures live GPU-rendered rrweb playback (with Region Capture CropTarget + fallback rect crop),
 * composites a crisp 1280x720 Insights, Analytics & Key Details Executive HUD onto an offscreen
 * canvas at 30 FPS, and encodes a genuine fast-start H.264 (.mp4) file via Mediabunny + WebCodecs
 * (with automatic native MediaRecorder fallback).
 */
import {
    Output,
    Mp4OutputFormat,
    BufferTarget,
    CanvasSource,
    QUALITY_HIGH,
    canEncodeVideo,
} from 'mediabunny';

const VIDEO_W = 1280;
const VIDEO_H = 720;
const TARGET_FPS = 30;
const FRAME_INTERVAL_MS = Math.round(1000 / TARGET_FPS);

function formatClock(ms) {
    const totalSec = Math.max(0, Math.floor((ms || 0) / 1000));
    const m = Math.floor(totalSec / 60);
    const s = totalSec % 60;
    return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
}

function truncateText(ctx, text, maxWidth) {
    const str = String(text ?? '').replace(/\s+/g, ' ').trim();
    if (!str) return '';
    if (ctx.measureText(str).width <= maxWidth) return str;
    let lo = 0;
    let hi = str.length;
    while (lo < hi) {
        const mid = Math.ceil((lo + hi) / 2);
        if (ctx.measureText(str.slice(0, mid) + '…').width <= maxWidth) {
            lo = mid;
        } else {
            hi = mid - 1;
        }
    }
    return str.slice(0, Math.max(1, lo)) + '…';
}

function drawRoundedRect(ctx, x, y, w, h, r) {
    const radius = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + radius, y);
    ctx.arcTo(x + w, y, x + w, y + h, radius);
    ctx.arcTo(x + w, y + h, x, y + h, radius);
    ctx.arcTo(x, y + h, x, y, radius);
    ctx.arcTo(x, y, x + w, y, radius);
    ctx.closePath();
}

function drawPill(ctx, x, y, text, bgColor, textColor, borderColor = null, font = '700 11px system-ui, -apple-system, Segoe UI, sans-serif') {
    ctx.save();
    ctx.font = font;
    const label = String(text ?? '');
    const textW = ctx.measureText(label).width;
    const padX = 9;
    const h = 21;
    const w = Math.ceil(textW + padX * 2);
    drawRoundedRect(ctx, x, y, w, h, 999);
    ctx.fillStyle = bgColor;
    ctx.fill();
    if (borderColor) {
        ctx.strokeStyle = borderColor;
        ctx.lineWidth = 1;
        ctx.stroke();
    }
    ctx.fillStyle = textColor;
    ctx.textBaseline = 'middle';
    ctx.fillText(label, x + padX, y + h / 2 + 0.5);
    ctx.restore();
    return w;
}

function getChannelColors(channel) {
    const c = String(channel || 'Direct').toLowerCase();
    if (c.includes('google ads')) return { bg: 'rgba(245, 158, 11, 0.2)', fg: '#fcd34d', border: 'rgba(245, 158, 11, 0.45)' };
    if (c.includes('instagram')) return { bg: 'rgba(236, 72, 153, 0.2)', fg: '#f9a8d4', border: 'rgba(236, 72, 153, 0.45)' };
    if (c.includes('facebook') || c.includes('meta')) return { bg: 'rgba(59, 130, 246, 0.22)', fg: '#93c5fd', border: 'rgba(59, 130, 246, 0.45)' };
    if (c.includes('organic')) return { bg: 'rgba(16, 185, 129, 0.2)', fg: '#6ee7b7', border: 'rgba(16, 185, 129, 0.45)' };
    if (c.includes('referral') || c.includes('email')) return { bg: 'rgba(168, 85, 247, 0.22)', fg: '#d8b4fe', border: 'rgba(168, 85, 247, 0.45)' };
    return { bg: 'rgba(148, 163, 184, 0.18)', fg: '#cbd5e1', border: 'rgba(148, 163, 184, 0.35)' };
}

function getIntentColors(label) {
    const l = String(label || 'Browsing').toLowerCase();
    if (l.includes('high')) return { bg: 'rgba(16, 185, 129, 0.22)', fg: '#6ee7b7', border: 'rgba(16, 185, 129, 0.5)', bar: '#10b981' };
    if (l.includes('engaged')) return { bg: 'rgba(245, 158, 11, 0.22)', fg: '#fcd34d', border: 'rgba(245, 158, 11, 0.5)', bar: '#f59e0b' };
    if (l.includes('bounce')) return { bg: 'rgba(244, 63, 94, 0.22)', fg: '#fda4af', border: 'rgba(244, 63, 94, 0.5)', bar: '#fb7185' };
    return { bg: 'rgba(148, 163, 184, 0.2)', fg: '#cbd5e1', border: 'rgba(148, 163, 184, 0.4)', bar: '#94a3b8' };
}

/**
 * Draw one composite 1280x720 HD video frame onto the canvas.
 */
function renderCompositeFrame(ctx, state) {
    const {
        videoEl,
        frameEl,
        isCropped,
        displaySurface,
        includeHud,
        session,
        insights,
        pages,
        speed,
        getPlaybackState,
    } = state;

    const pb = getPlaybackState ? getPlaybackState() : { currentMs: 0, totalMs: 0, progress: 0 };
    const currentMs = Math.max(0, Number(pb.currentMs || 0));
    const totalMs = Math.max(1, Number(pb.totalMs || (insights?.metrics?.duration_ms || (session?.duration_seconds || 0) * 1000) || 1));
    const progress = Math.max(0, Math.min(1, Number(pb.progress ?? (currentMs / totalMs))));

    // Determine currently active page from timeline offsets
    const pageList = Array.isArray(pages) && pages.length > 0
        ? pages
        : [{ path: insights?.journey?.landing_page || session?.landing_page || '/', offset_ms: 0 }];
    let activePageIdx = 0;
    for (let i = 0; i < pageList.length; i++) {
        if (currentMs >= Number(pageList[i].offset_ms || 0)) {
            activePageIdx = i;
        }
    }
    const activePagePath = pageList[activePageIdx]?.path || '/';

    // 1. Deep dark canvas background
    ctx.fillStyle = '#060a13';
    ctx.fillRect(0, 0, VIDEO_W, VIDEO_H);

    // 2. Top Branded Cinema Header (0..1280 x 0..48)
    const headerH = 48;
    const footerH = 46;
    ctx.fillStyle = '#0c1322';
    ctx.fillRect(0, 0, VIDEO_W, headerH);
    ctx.fillStyle = 'rgba(255,255,255,0.08)';
    ctx.fillRect(0, headerH - 1, VIDEO_W, 1);

    // Brand badge + Title
    const brandW = drawPill(ctx, 16, 13, 'DUNES DISCOVERY', 'rgba(245, 158, 11, 0.2)', '#fbbf24', 'rgba(245, 158, 11, 0.45)', '800 10px system-ui, -apple-system, Segoe UI, sans-serif');
    ctx.fillStyle = '#f8fafc';
    ctx.font = '800 14px system-ui, -apple-system, Segoe UI, sans-serif';
    ctx.textBaseline = 'middle';
    ctx.fillText('Session Replay & Analytics', 16 + brandW + 12, 24);

    ctx.fillStyle = '#94a3b8';
    ctx.font = '600 11px ui-monospace, SFMono-Regular, Menlo, Consolas, monospace';
    const sidText = truncateText(ctx, session?.session_id || 'session', 240);
    ctx.fillText(sidText, 16 + brandW + 216, 24);

    // Header right metadata pills
    const channel = insights?.attribution?.channel || session?.traffic_channel || 'Direct';
    const chColors = getChannelColors(channel);
    const speedLabel = `${speed}x Speed`;
    const dateLabel = insights?.recorded_at || session?.created_at || '';

    ctx.save();
    ctx.font = '700 11px system-ui, -apple-system, Segoe UI, sans-serif';
    const speedW = ctx.measureText(speedLabel).width + 18;
    const chW = ctx.measureText(channel).width + 18;
    drawPill(ctx, VIDEO_W - 16 - speedW, 13, speedLabel, 'rgba(30, 41, 59, 0.95)', '#f8fafc', 'rgba(148, 163, 184, 0.3)');
    drawPill(ctx, VIDEO_W - 16 - speedW - 8 - chW, 13, channel, chColors.bg, chColors.fg, chColors.border);

    if (dateLabel) {
        ctx.fillStyle = '#94a3b8';
        ctx.font = '600 11px system-ui, -apple-system, Segoe UI, sans-serif';
        ctx.textAlign = 'right';
        ctx.fillText(dateLabel, VIDEO_W - 16 - speedW - 8 - chW - 14, 24);
    }
    ctx.restore();

    // 3. Left Replay Cinema Region
    const stageW = includeHud ? 864 : VIDEO_W;
    const stageY = headerH;
    const stageH = VIDEO_H - headerH - footerH;
    const pad = 12;
    const boxX = pad;
    const boxY = stageY + pad;
    const boxW = stageW - pad * 2;
    const boxH = stageH - pad * 2;

    // Frame backdrop
    drawRoundedRect(ctx, boxX, boxY, boxW, boxH, 12);
    ctx.fillStyle = '#090e1a';
    ctx.fill();
    ctx.strokeStyle = 'rgba(255,255,255,0.1)';
    ctx.lineWidth = 1;
    ctx.stroke();

    // Draw captured live video frame inside rounded viewport clip
    if (videoEl && videoEl.readyState >= 2 && videoEl.videoWidth > 0 && videoEl.videoHeight > 0) {
        let sx = 0;
        let sy = 0;
        let sw = videoEl.videoWidth;
        let sh = videoEl.videoHeight;

        if (!isCropped && displaySurface === 'browser' && frameEl) {
            const rect = frameEl.getBoundingClientRect();
            const vw = Math.max(1, window.innerWidth);
            const vh = Math.max(1, window.innerHeight);
            if (rect.width > 20 && rect.height > 20) {
                const scaleX = videoEl.videoWidth / vw;
                const scaleY = videoEl.videoHeight / vh;
                sx = Math.max(0, Math.round(rect.left * scaleX));
                sy = Math.max(0, Math.round(rect.top * scaleY));
                sw = Math.min(videoEl.videoWidth - sx, Math.round(rect.width * scaleX));
                sh = Math.min(videoEl.videoHeight - sy, Math.round(rect.height * scaleY));
            }
        }

        if (sw > 4 && sh > 4) {
            const innerPad = 4;
            const availW = boxW - innerPad * 2;
            const availH = boxH - innerPad * 2;
            const scale = Math.min(availW / sw, availH / sh);
            const dw = Math.round(sw * scale);
            const dh = Math.round(sh * scale);
            const dx = Math.round(boxX + innerPad + (availW - dw) / 2);
            const dy = Math.round(boxY + innerPad + (availH - dh) / 2);

            ctx.save();
            drawRoundedRect(ctx, boxX + 2, boxY + 2, boxW - 4, boxH - 4, 10);
            ctx.clip();
            ctx.imageSmoothingEnabled = true;
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(videoEl, sx, sy, sw, sh, dx, dy, dw, dh);
            ctx.restore();
        }
    }

    // 4. Bottom Playback Progress Bar (under Replay Cinema)
    const barY = VIDEO_H - footerH;
    ctx.fillStyle = '#0c1322';
    ctx.fillRect(0, barY, stageW, footerH);
    ctx.fillStyle = 'rgba(255,255,255,0.08)';
    ctx.fillRect(0, barY, stageW, 1);

    // Golden Progress Track
    const trackX = 16;
    const trackY = barY + 9;
    const trackW = stageW - 32;
    const trackH = 5;
    drawRoundedRect(ctx, trackX, trackY, trackW, trackH, 999);
    ctx.fillStyle = 'rgba(255,255,255,0.14)';
    ctx.fill();

    const fillW = Math.max(4, Math.round(trackW * progress));
    drawRoundedRect(ctx, trackX, trackY, fillW, trackH, 999);
    const grad = ctx.createLinearGradient(trackX, trackY, trackX + trackW, trackY);
    grad.addColorStop(0, '#f59e0b');
    grad.addColorStop(1, '#f97316');
    ctx.fillStyle = grad;
    ctx.fill();

    // Bottom Left: Current Page & Compact Info
    ctx.textBaseline = 'middle';
    ctx.fillStyle = '#94a3b8';
    ctx.font = '700 10px system-ui, -apple-system, Segoe UI, sans-serif';
    ctx.fillText('ACTIVE PAGE:', 16, barY + 30);

    ctx.fillStyle = '#e2e8f0';
    ctx.font = '600 11px ui-monospace, SFMono-Regular, Menlo, Consolas, monospace';
    const maxPageW = includeHud ? 500 : 820;
    ctx.fillText(truncateText(ctx, activePagePath, maxPageW), 94, barY + 30);

    // Bottom Right: Monospace Clock
    ctx.save();
    ctx.textAlign = 'right';
    ctx.fillStyle = '#fbbf24';
    ctx.font = '700 12px ui-monospace, SFMono-Regular, Menlo, Consolas, monospace';
    const clockStr = `${formatClock(currentMs)} / ${formatClock(totalMs)}`;
    ctx.fillText(clockStr, stageW - 16, barY + 30);
    ctx.restore();

    // If Viewport-Only mode, draw compact footer summary & finish
    if (!includeHud) {
        return;
    }

    // =========================================================================
    // 5. RIGHT INSIGHTS, ANALYTICS & KEY DETAILS EXECUTIVE SIDEBAR (864..1280)
    // =========================================================================
    const sideX = 864;
    const sideW = VIDEO_W - sideX; // 416px
    ctx.fillStyle = '#0b1120';
    ctx.fillRect(sideX, headerH, sideW, VIDEO_H - headerH);
    ctx.fillStyle = 'rgba(255,255,255,0.09)';
    ctx.fillRect(sideX, headerH, 1, VIDEO_H - headerH);

    const cx = sideX + 16;
    const cw = sideW - 32; // 384px
    let curY = headerH + 12;

    const visitor = insights?.visitor || {};
    const attribution = insights?.attribution || {};
    const metrics = insights?.metrics || {};
    const lead = insights?.linked_lead || null;
    const intentLabel = insights?.engagement_label || session?.engagement_label || 'Browsing';
    const intentColors = getIntentColors(intentLabel);

    const drawCardBg = (y, h, border = 'rgba(255,255,255,0.09)', fill = '#111827') => {
        drawRoundedRect(ctx, cx, y, cw, h, 11);
        ctx.fillStyle = fill;
        ctx.fill();
        ctx.strokeStyle = border;
        ctx.lineWidth = 1;
        ctx.stroke();
    };

    const drawSectionLabel = (label, y) => {
        ctx.fillStyle = '#94a3b8';
        ctx.font = '800 9.5px system-ui, -apple-system, Segoe UI, sans-serif';
        ctx.textBaseline = 'middle';
        ctx.fillText(label, cx + 12, y);
    };

    // --- CARD 1: VISITOR & DEVICE PROFILE (h = 104) ---
    const c1H = 104;
    drawCardBg(curY, c1H);
    drawSectionLabel('VISITOR & DEVICE PROFILE', curY + 17);

    ctx.save();
    ctx.font = '700 10px system-ui, -apple-system, Segoe UI, sans-serif';
    const intW = ctx.measureText(intentLabel).width + 18;
    drawPill(ctx, cx + cw - 12 - intW, curY + 7, intentLabel, intentColors.bg, intentColors.fg, intentColors.border, '700 10px system-ui, -apple-system, Segoe UI, sans-serif');
    ctx.restore();

    const geoLabel = `${visitor.city || session?.city || 'Unknown City'}, ${visitor.country || session?.country || 'Global'}`;
    ctx.fillStyle = '#f8fafc';
    ctx.font = '800 13.5px system-ui, -apple-system, Segoe UI, sans-serif';
    ctx.textBaseline = 'middle';
    ctx.fillText(truncateText(ctx, geoLabel, cw - 24), cx + 12, curY + 42);

    ctx.fillStyle = '#fbbf24';
    ctx.font = '600 11px ui-monospace, SFMono-Regular, Menlo, Consolas, monospace';
    const ipStr = visitor.client_ip || session?.client_ip || 'N/A';
    const vpStr = `${visitor.viewport_width || 1280}×${visitor.viewport_height || 800}`;
    ctx.fillText(`IP: ${truncateText(ctx, ipStr, 210)}`, cx + 12, curY + 64);

    ctx.save();
    ctx.textAlign = 'right';
    ctx.fillStyle = '#94a3b8';
    ctx.font = '600 10.5px ui-monospace, SFMono-Regular, Menlo, Consolas, monospace';
    ctx.fillText(`VP ${vpStr}`, cx + cw - 12, curY + 64);
    ctx.restore();

    ctx.fillStyle = '#cbd5e1';
    ctx.font = '600 11px system-ui, -apple-system, Segoe UI, sans-serif';
    const devLine = `${visitor.device_type || session?.device_type || 'Desktop'}  •  ${visitor.browser_name || session?.browser_name || 'Browser'}  •  ${visitor.os_name || session?.os_name || 'OS'}`;
    ctx.fillText(truncateText(ctx, devLine, cw - 24), cx + 12, curY + 86);

    curY += c1H + 10;

    // --- CARD 2: TRAFFIC & ACQUISITION INSIGHTS (h = 98) ---
    const c2H = 98;
    drawCardBg(curY, c2H);
    drawSectionLabel('TRAFFIC & ACQUISITION', curY + 17);

    let badgeRightX = cx + cw - 12;
    if (attribution.has_gclid) {
        const gw = 54;
        drawPill(ctx, badgeRightX - gw, curY + 7, 'GCLID', 'rgba(245, 158, 11, 0.22)', '#fcd34d', 'rgba(245, 158, 11, 0.5)', '800 9.5px ui-monospace, monospace');
        badgeRightX -= gw + 6;
    }
    if (attribution.has_fbclid) {
        const fw = 60;
        drawPill(ctx, badgeRightX - fw, curY + 7, 'FBCLID', 'rgba(59, 130, 246, 0.22)', '#93c5fd', 'rgba(59, 130, 246, 0.5)', '800 9.5px ui-monospace, monospace');
    }

    const chPillW = drawPill(ctx, cx + 12, curY + 32, channel, chColors.bg, chColors.fg, chColors.border, '800 11px system-ui, -apple-system, Segoe UI, sans-serif');
    ctx.fillStyle = '#cbd5e1';
    ctx.font = '600 11px system-ui, -apple-system, Segoe UI, sans-serif';
    ctx.textBaseline = 'middle';
    const srcDetail = attribution.source_detail || session?.source_detail || 'Direct / Typed URL';
    ctx.fillText(truncateText(ctx, srcDetail, cw - 32 - chPillW), cx + 12 + chPillW + 10, curY + 43);

    const landing = insights?.journey?.landing_page || session?.landing_page || '/';
    const exitPg = insights?.journey?.exit_page || session?.exit_page || landing;
    ctx.fillStyle = '#94a3b8';
    ctx.font = '600 10.5px ui-monospace, SFMono-Regular, Menlo, Consolas, monospace';
    const routeLine = landing !== exitPg ? `${landing}  →  ${exitPg}` : `Entry: ${landing}`;
    ctx.fillText(truncateText(ctx, routeLine, cw - 24), cx + 12, curY + 77);

    curY += c2H + 10;

    // --- CARD 3: BEHAVIORAL ANALYTICS (h = 132) ---
    const c3H = 132;
    drawCardBg(curY, c3H);
    drawSectionLabel('BEHAVIORAL ANALYTICS', curY + 17);

    ctx.save();
    ctx.textAlign = 'right';
    ctx.fillStyle = '#e2e8f0';
    ctx.font = '700 11px ui-monospace, SFMono-Regular, Menlo, Consolas, monospace';
    ctx.fillText(`Duration: ${metrics.formatted_duration || session?.formatted_duration || '0s'}`, cx + cw - 12, curY + 17);
    ctx.restore();

    // Scroll depth progress bar
    const scrollPct = Math.max(0, Math.min(100, Number(metrics.max_scroll_percent ?? session?.max_scroll_percent ?? 0)));
    ctx.fillStyle = '#cbd5e1';
    ctx.font = '600 11px system-ui, -apple-system, Segoe UI, sans-serif';
    ctx.fillText('Max Scroll Depth', cx + 12, curY + 41);
    ctx.save();
    ctx.textAlign = 'right';
    ctx.fillStyle = '#f8fafc';
    ctx.font = '800 11px ui-monospace, monospace';
    ctx.fillText(`${scrollPct}%`, cx + cw - 12, curY + 41);
    ctx.restore();

    drawRoundedRect(ctx, cx + 12, curY + 52, cw - 24, 7, 999);
    ctx.fillStyle = 'rgba(255,255,255,0.12)';
    ctx.fill();
    if (scrollPct > 0) {
        drawRoundedRect(ctx, cx + 12, curY + 52, Math.max(6, Math.round(((cw - 24) * scrollPct) / 100)), 7, 999);
        ctx.fillStyle = intentColors.bar;
        ctx.fill();
    }

    // 4 KPI Mini-Tiles
    const kpis = [
        { label: 'CLICKS', val: String(metrics.clicks_count ?? session?.clicks_count ?? 0), color: '#fbbf24' },
        { label: 'INPUTS', val: String(metrics.form_inputs ?? 0), color: '#38bdf8' },
        { label: 'PAGES', val: String(metrics.pages_count ?? session?.pages_count ?? 1), color: '#34d399' },
        { label: 'EVENTS', val: String(metrics.events_count ?? session?.events_count ?? 0), color: '#e2e8f0' },
    ];
    const tileGap = 8;
    const tileW = Math.floor((cw - 24 - tileGap * 3) / 4);
    const tileY = curY + 70;
    const tileH = 50;
    kpis.forEach((k, idx) => {
        const tx = cx + 12 + idx * (tileW + tileGap);
        drawRoundedRect(ctx, tx, tileY, tileW, tileH, 8);
        ctx.fillStyle = 'rgba(255,255,255,0.04)';
        ctx.fill();
        ctx.strokeStyle = 'rgba(255,255,255,0.07)';
        ctx.lineWidth = 1;
        ctx.stroke();

        ctx.save();
        ctx.textAlign = 'center';
        ctx.fillStyle = k.color;
        ctx.font = '800 15px ui-monospace, SFMono-Regular, Menlo, Consolas, monospace';
        ctx.fillText(k.val, tx + tileW / 2, tileY + 21);
        ctx.fillStyle = '#94a3b8';
        ctx.font = '700 9px system-ui, -apple-system, Segoe UI, sans-serif';
        ctx.fillText(k.label, tx + tileW / 2, tileY + 38);
        ctx.restore();
    });

    curY += c3H + 10;

    // --- CARD 4: LEAD & CONVERSION DETAILS (h = 132) ---
    const c4H = 132;
    if (lead) {
        drawCardBg(curY, c4H, 'rgba(16, 185, 129, 0.42)', 'rgba(6, 78, 59, 0.22)');
        drawSectionLabel('LINKED LEAD & CONVERSION', curY + 17);

        const leadTag = `${lead.type || 'Lead'}${lead.reference ? ' #' + lead.reference : ''}`;
        ctx.save();
        ctx.font = '800 9.5px ui-monospace, monospace';
        const ltW = ctx.measureText(leadTag).width + 18;
        drawPill(ctx, cx + cw - 12 - ltW, curY + 7, leadTag, 'rgba(16, 185, 129, 0.25)', '#6ee7b7', 'rgba(16, 185, 129, 0.5)', '800 9.5px ui-monospace, monospace');
        ctx.restore();

        ctx.fillStyle = '#f8fafc';
        ctx.font = '800 13px system-ui, -apple-system, Segoe UI, sans-serif';
        ctx.fillText(truncateText(ctx, lead.name || 'Guest Inquiry', cw - 110), cx + 12, curY + 42);

        if (lead.total_aed !== null && lead.total_aed !== undefined && Number(lead.total_aed) > 0) {
            ctx.save();
            ctx.textAlign = 'right';
            ctx.fillStyle = '#6ee7b7';
            ctx.font = '800 12px ui-monospace, monospace';
            ctx.fillText(`AED ${Number(lead.total_aed).toFixed(0)}`, cx + cw - 12, curY + 42);
            ctx.restore();
        }

        ctx.fillStyle = '#fcd34d';
        ctx.font = '600 11px ui-monospace, SFMono-Regular, Menlo, Consolas, monospace';
        ctx.fillText(truncateText(ctx, `Phone: ${lead.phone || '—'}`, cw - 24), cx + 12, curY + 65);

        ctx.fillStyle = '#cbd5e1';
        ctx.font = '600 11px system-ui, -apple-system, Segoe UI, sans-serif';
        ctx.fillText(truncateText(ctx, `Email: ${lead.email || '—'}`, cw - 24), cx + 12, curY + 86);

        ctx.fillStyle = '#94a3b8';
        ctx.font = '600 10.5px system-ui, -apple-system, Segoe UI, sans-serif';
        const tourStatus = `${lead.tour_name || 'General Inquiry'}  •  ${lead.status || 'New'}`;
        ctx.fillText(truncateText(ctx, tourStatus, cw - 24), cx + 12, curY + 109);
    } else {
        drawCardBg(curY, c4H);
        drawSectionLabel('CONVERSION & SESSION STATUS', curY + 17);

        const isConverted = !!session?.has_inquiry;
        drawPill(
            ctx,
            cx + 12,
            curY + 33,
            isConverted ? 'Lead / Inquiry Detected' : 'Browsing Session (No Lead Submitted)',
            isConverted ? 'rgba(16, 185, 129, 0.2)' : 'rgba(148, 163, 184, 0.16)',
            isConverted ? '#6ee7b7' : '#cbd5e1',
            isConverted ? 'rgba(16, 185, 129, 0.45)' : 'rgba(148, 163, 184, 0.3)',
            '700 11px system-ui, -apple-system, Segoe UI, sans-serif'
        );

        ctx.fillStyle = '#cbd5e1';
        ctx.font = '600 11px system-ui, -apple-system, Segoe UI, sans-serif';
        ctx.fillText(`Recording Archive: ${metrics.file_size || session?.file_size || '0 KB'} (Gzipped DOM)`, cx + 12, curY + 75);

        ctx.fillStyle = '#94a3b8';
        ctx.font = '600 11px system-ui, -apple-system, Segoe UI, sans-serif';
        ctx.fillText(`Protection: ${session?.is_starred ? 'Starred (Permanent)' : 'Auto-Purge Retention Policy'}`, cx + 12, curY + 97);

        ctx.fillStyle = '#34d399';
        ctx.font = '700 10.5px system-ui, -apple-system, Segoe UI, sans-serif';
        ctx.fillText('● Real Unmasked DOM & Form Input Capture', cx + 12, curY + 117);
    }

    curY += c4H + 10;

    // --- CARD 5: LIVE PAGE JOURNEY TIMELINE (fills remaining height to bottom) ---
    const c5H = Math.max(118, VIDEO_H - curY - 12);
    drawCardBg(curY, c5H);
    drawSectionLabel(`PAGE JOURNEY TIMELINE (${pageList.length})`, curY + 17);

    const maxVisiblePages = Math.min(4, Math.floor((c5H - 34) / 26));
    let startIdx = Math.max(0, activePageIdx - maxVisiblePages + 1);
    if (startIdx + maxVisiblePages > pageList.length) {
        startIdx = Math.max(0, pageList.length - maxVisiblePages);
    }

    for (let i = 0; i < maxVisiblePages && startIdx + i < pageList.length; i++) {
        const pIdx = startIdx + i;
        const pg = pageList[pIdx];
        const rowY = curY + 32 + i * 26;
        const isActive = pIdx === activePageIdx;

        if (isActive) {
            drawRoundedRect(ctx, cx + 8, rowY, cw - 16, 22, 6);
            ctx.fillStyle = 'rgba(245, 158, 11, 0.18)';
            ctx.fill();
            ctx.strokeStyle = 'rgba(245, 158, 11, 0.45)';
            ctx.lineWidth = 1;
            ctx.stroke();
        }

        // Indicator dot
        ctx.beginPath();
        ctx.arc(cx + 18, rowY + 11, 3.5, 0, Math.PI * 2);
        ctx.fillStyle = isActive ? '#fbbf24' : '#475569';
        ctx.fill();

        // Offset time
        ctx.fillStyle = isActive ? '#fcd34d' : '#94a3b8';
        ctx.font = '700 10.5px ui-monospace, SFMono-Regular, Menlo, Consolas, monospace';
        ctx.textBaseline = 'middle';
        ctx.fillText(formatClock(pg.offset_ms || 0), cx + 28, rowY + 11);

        // Path
        ctx.fillStyle = isActive ? '#ffffff' : '#cbd5e1';
        ctx.font = isActive ? '700 11px ui-monospace, monospace' : '500 11px ui-monospace, monospace';
        ctx.fillText(truncateText(ctx, pg.path || '/', cw - 92), cx + 74, rowY + 11);
    }
}

function triggerBlobDownload(blob, filename) {
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = filename;
    a.style.display = 'none';
    document.body.appendChild(a);
    a.click();
    setTimeout(() => {
        a.remove();
        URL.revokeObjectURL(url);
    }, 3000);
}

function sanitizeFileSegment(val) {
    return String(val || 'session').replace(/[^a-zA-Z0-9_-]/g, '-').replace(/-+/g, '-').slice(0, 64);
}

/**
 * Download structured session analytics, attribution, linked lead & journey timeline as JSON.
 */
function downloadInsightsJson(session, insights, pages) {
    const payload = {
        exported_at: new Date().toISOString(),
        source: 'Dunes Discovery Tourism CMS — Session Recordings & Replay Hub',
        recording: session || {},
        insights: insights || {},
        journey_pages: Array.isArray(pages) ? pages : [],
    };
    const blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json;charset=utf-8' });
    const sid = sanitizeFileSegment(session?.session_id || session?.id);
    const dateStamp = new Date().toISOString().slice(0, 10);
    triggerBlobDownload(blob, `dunes-session-insights-${sid}-${dateStamp}.json`);
}

/**
 * Start capturing the active session replay into a genuine HD 720p (.mp4) video file.
 */
async function startMp4Export(options) {
    const {
        frameEl,
        session,
        insights,
        pages,
        speed = 2,
        includeHud = true,
        getPlaybackState,
        onStatus,
        onProgress,
        onCompleted,
        onError,
    } = options;

    if (!navigator.mediaDevices || typeof navigator.mediaDevices.getDisplayMedia !== 'function') {
        throw new Error('This browser does not support tab screen capture (getDisplayMedia). Please use Chrome, Edge, or a desktop browser.');
    }

    onStatus?.('Select this browser tab in the prompt to start HD MP4 recording...');

    let stream;
    try {
        stream = await navigator.mediaDevices.getDisplayMedia({
            video: {
                displaySurface: 'browser',
                frameRate: { ideal: TARGET_FPS, max: TARGET_FPS },
            },
            audio: false,
            preferCurrentTab: true,
            selfBrowserSurface: 'include',
            surfaceSwitching: 'exclude',
        });
    } catch (err) {
        if (err && (err.name === 'NotAllowedError' || err.name === 'AbortError')) {
            throw new Error('MP4 recording canceled. Click Export MP4 and allow capturing this tab to download the video.');
        }
        throw err;
    }

    const videoTrack = stream.getVideoTracks()[0];
    if (!videoTrack) {
        stream.getTracks().forEach((t) => t.stop());
        throw new Error('No video track was captured from the browser tab.');
    }

    const trackSettings = typeof videoTrack.getSettings === 'function' ? videoTrack.getSettings() : {};
    const displaySurface = trackSettings.displaySurface || 'browser';

    // Hardware Region Capture (Chrome / Edge 104+): crop strictly to the rrweb replay frame element
    let isCropped = false;
    if (
        frameEl &&
        typeof window.CropTarget !== 'undefined' &&
        typeof window.CropTarget.fromElement === 'function' &&
        typeof videoTrack.cropTo === 'function'
    ) {
        try {
            const cropTarget = await window.CropTarget.fromElement(frameEl);
            await videoTrack.cropTo(cropTarget);
            isCropped = true;
        } catch (cropErr) {
            isCropped = false;
        }
    }

    // Attach hidden video element for frame blitting onto our 1280x720 HD canvas
    const videoEl = document.createElement('video');
    videoEl.srcObject = stream;
    videoEl.muted = true;
    videoEl.playsInline = true;
    await videoEl.play();

    // Wait briefly for valid video dimensions
    await new Promise((resolve) => {
        if (videoEl.readyState >= 2 && videoEl.videoWidth > 0) {
            resolve();
            return;
        }
        const timer = setTimeout(resolve, 1200);
        videoEl.addEventListener('loadeddata', () => {
            clearTimeout(timer);
            resolve();
        }, { once: true });
    });

    const canvas = document.createElement('canvas');
    canvas.width = VIDEO_W;
    canvas.height = VIDEO_H;
    const ctx = canvas.getContext('2d', { alpha: false });

    const renderState = {
        videoEl,
        frameEl,
        isCropped,
        displaySurface,
        includeHud,
        session,
        insights,
        pages,
        speed,
        getPlaybackState,
    };

    // Draw initial frame immediately before starting encoder
    renderCompositeFrame(ctx, renderState);

    // Choose encoder tier: Tier 1 = Mediabunny WebCodecs H.264 Fast-Start MP4 (gold standard)
    let useMediabunny = false;
    try {
        if (typeof window.VideoEncoder !== 'undefined') {
            useMediabunny = await canEncodeVideo('avc', { width: VIDEO_W, height: VIDEO_H });
        }
    } catch (e) {
        useMediabunny = false;
    }

    let output = null;
    let bufferTarget = null;
    let canvasSource = null;
    let mediaRecorder = null;
    let recordedChunks = [];
    let chosenMime = 'video/mp4';
    let chosenExt = 'mp4';

    const sid = sanitizeFileSegment(session?.session_id || session?.id);
    const dateStamp = new Date().toISOString().slice(0, 10);

    if (useMediabunny) {
        bufferTarget = new BufferTarget();
        output = new Output({
            format: new Mp4OutputFormat({ fastStart: 'in-memory' }),
            target: bufferTarget,
        });

        const lead = insights?.linked_lead;
        const descParts = [
            `Location: ${insights?.visitor?.city || 'Unknown'}, ${insights?.visitor?.country || 'Global'}`,
            `Source: ${insights?.attribution?.channel || 'Direct'}`,
            `Scroll: ${insights?.metrics?.max_scroll_percent ?? 0}%`,
            `Clicks: ${insights?.metrics?.clicks_count ?? 0}`,
            `Inputs: ${insights?.metrics?.form_inputs ?? 0}`,
            lead ? `Lead: ${lead.type} (${lead.name || ''} ${lead.phone || ''} ${lead.email || ''})`.trim() : null,
        ].filter(Boolean);

        output.setMetadataTags({
            title: `Session Replay ${session?.session_id || ''}`.trim(),
            artist: 'Dunes Discovery Tourism CMS',
            album: 'Session Recordings & Behavioral Telemetry',
            date: new Date(),
            description: descParts.join(' | '),
            comment: JSON.stringify({
                session_id: session?.session_id,
                channel: insights?.attribution?.channel,
                visitor: insights?.visitor,
                metrics: insights?.metrics,
                linked_lead: lead || null,
            }),
        });

        canvasSource = new CanvasSource(canvas, {
            codec: 'avc',
            quality: QUALITY_HIGH,
            keyFrameInterval: 2,
        });

        output.addVideoTrack(canvasSource, {
            frameRate: TARGET_FPS,
            name: 'Dunes Session Replay HD',
        });

        await output.start();
    } else {
        // Tier 2 Fallback: Native MediaRecorder preferring MP4 containers first
        const candidates = [
            { mime: 'video/mp4;codecs=avc1.42E01E', ext: 'mp4' },
            { mime: 'video/mp4;codecs=avc1', ext: 'mp4' },
            { mime: 'video/mp4', ext: 'mp4' },
            { mime: 'video/webm;codecs=vp9', ext: 'webm' },
            { mime: 'video/webm;codecs=vp8', ext: 'webm' },
            { mime: 'video/webm', ext: 'webm' },
        ];
        let picked = null;
        if (typeof window.MediaRecorder !== 'undefined') {
            for (const c of candidates) {
                if (window.MediaRecorder.isTypeSupported(c.mime)) {
                    picked = c;
                    break;
                }
            }
        }
        if (!picked) {
            stream.getTracks().forEach((t) => t.stop());
            throw new Error('This browser does not support MP4 or WebM video encoding. Please use Chrome, Edge, or Safari.');
        }

        chosenMime = picked.mime;
        chosenExt = picked.ext;
        const canvasStream = canvas.captureStream(TARGET_FPS);
        mediaRecorder = new window.MediaRecorder(canvasStream, {
            mimeType: chosenMime,
            videoBitsPerSecond: 4_500_000,
        });
        mediaRecorder.ondataavailable = (ev) => {
            if (ev.data && ev.data.size > 0) {
                recordedChunks.push(ev.data);
            }
        };
        mediaRecorder.start(250);
    }

    let stopped = false;
    let finalizing = false;
    let frameBusy = false;
    let frameCount = 0;
    let lastTimestampSec = -1;
    const startedAtPerf = performance.now();

    const cleanupMedia = () => {
        try { stream.getTracks().forEach((t) => t.stop()); } catch (e) {}
        try {
            videoEl.pause();
            videoEl.srcObject = null;
        } catch (e) {}
    };

    const captureTick = async () => {
        if (stopped || finalizing || frameBusy) return;
        frameBusy = true;
        try {
            renderCompositeFrame(ctx, renderState);
            const elapsedSec = Math.max(0, (performance.now() - startedAtPerf) / 1000);
            const tsSec = elapsedSec <= lastTimestampSec ? lastTimestampSec + (1 / TARGET_FPS) : elapsedSec;
            lastTimestampSec = tsSec;

            if (useMediabunny && canvasSource) {
                await canvasSource.add(tsSec, 1 / TARGET_FPS);
            }
            frameCount++;
            onProgress?.({ frameCount, elapsedSec });
        } catch (err) {
            if (!stopped && !finalizing) {
                await cancel();
                onError?.(err);
            }
        } finally {
            frameBusy = false;
        }
    };

    const tickInterval = setInterval(captureTick, FRAME_INTERVAL_MS);

    const finishNow = async () => {
        if (stopped || finalizing) return;
        finalizing = true;
        clearInterval(tickInterval);

        onStatus?.('Encoding & finalizing HD MP4 video file...');

        // Wait for any in-flight frame encode to settle
        let waitSpins = 0;
        while (frameBusy && waitSpins < 40) {
            await new Promise((r) => setTimeout(r, 25));
            waitSpins++;
        }

        // Capture one clean final frame if none or very few were encoded
        if (frameCount < 2) {
            try {
                renderCompositeFrame(ctx, renderState);
                if (useMediabunny && canvasSource) {
                    const tsSec = Math.max(0, lastTimestampSec + (1 / TARGET_FPS));
                    await canvasSource.add(tsSec, 0.5);
                }
            } catch (e) {}
        }

        try {
            let finalBlob;
            if (useMediabunny && output && bufferTarget) {
                try { canvasSource?.close(); } catch (e) {}
                await output.finalize();
                if (!bufferTarget.buffer || bufferTarget.buffer.byteLength === 0) {
                    throw new Error('MP4 muxer returned an empty video buffer.');
                }
                finalBlob = new Blob([bufferTarget.buffer], { type: 'video/mp4' });
            } else if (mediaRecorder) {
                await new Promise((resolve) => {
                    if (mediaRecorder.state === 'inactive') {
                        resolve();
                        return;
                    }
                    mediaRecorder.addEventListener('stop', resolve, { once: true });
                    try { mediaRecorder.stop(); } catch (e) { resolve(); }
                });
                finalBlob = new Blob(recordedChunks, { type: chosenMime });
            }

            stopped = true;
            cleanupMedia();

            const filename = `dunes-session-replay-${sid}-${dateStamp}.${chosenExt}`;
            triggerBlobDownload(finalBlob, filename);

            onCompleted?.({
                filename,
                sizeBytes: finalBlob.size,
                format: chosenExt.toUpperCase(),
                encoder: useMediabunny ? 'H.264 / MP4 (Fast-Start)' : chosenMime,
            });
        } catch (err) {
            stopped = true;
            cleanupMedia();
            onError?.(err);
        }
    };

    const cancel = async () => {
        if (stopped) return;
        stopped = true;
        finalizing = true;
        clearInterval(tickInterval);
        try {
            if (useMediabunny && output) {
                try { canvasSource?.close(); } catch (e) {}
                await output.cancel();
            } else if (mediaRecorder && mediaRecorder.state !== 'inactive') {
                mediaRecorder.stop();
            }
        } catch (e) {}
        cleanupMedia();
    };

    // If admin clicks "Stop sharing" in browser banner mid-recording, save captured portion cleanly if >= 15 frames
    videoTrack.addEventListener('ended', () => {
        if (!stopped && !finalizing) {
            if (frameCount >= 15) {
                finishNow();
            } else {
                cancel().then(() => {
                    onError?.(new Error('Tab capture ended before enough frames were recorded.'));
                });
            }
        }
    });

    onStatus?.(`Recording HD MP4 (${speed}x)...`);

    return {
        finishNow,
        cancel,
        getEncoderLabel: () => (useMediabunny ? 'H.264 MP4' : chosenExt.toUpperCase()),
    };
}

window.DunesSessionMp4Exporter = {
    startMp4Export,
    downloadInsightsJson,
    isSupported: () => Boolean(navigator.mediaDevices && typeof navigator.mediaDevices.getDisplayMedia === 'function'),
};
