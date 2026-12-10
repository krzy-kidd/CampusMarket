import { useEffect, useRef } from 'react';
import './CursorGrid.css';

const clamp01 = (value) => Math.min(1, Math.max(0, value));

const CursorGrid = ({
  cellSize = 48,
  color = '#ffffff',
  highlight = 'area',
  gridStyle = 'lines',
  radius = 140,
  holdTime = 400,
  fadeDuration = 800,
  fillOpacity = 0.06,
  gridOpacity = 0.08,
  spotlight = 0.6,
  clickPulse = false,
  className = '',
  children,
  ...rest
}) => {
  const wrapRef = useRef(null);
  const canvasRef = useRef(null);

  useEffect(() => {
    const wrap = wrapRef.current;
    const canvas = canvasRef.current;
    if (!wrap || !canvas) return undefined;
    const ctx = canvas.getContext('2d');
    if (!ctx) return undefined;

    const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    const pointer = { x: 0, y: 0, active: false, lastMove: 0 };
    const cells = new Map();
    const pulses = [];
    let width = 0;
    let height = 0;
    let running = false;
    let rafId = 0;
    let lastClientX = 0;
    let lastClientY = 0;
    let hasLastClient = false;

    function resize() {
      const rect = wrap.getBoundingClientRect();
      width = rect.width;
      height = rect.height;
      const dpr = Math.min(window.devicePixelRatio || 1, 2);
      canvas.width = Math.max(1, Math.round(width * dpr));
      canvas.height = Math.max(1, Math.round(height * dpr));
      canvas.style.width = `${width}px`;
      canvas.style.height = `${height}px`;
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }

    function drawGrid() {
      if (gridStyle === 'none' || gridOpacity <= 0) return;
      ctx.save();
      ctx.globalAlpha = gridOpacity;
      ctx.fillStyle = color;
      ctx.strokeStyle = color;
      ctx.lineWidth = 1;
      if (gridStyle === 'dots') {
        for (let x = 0; x <= width; x += cellSize) {
          for (let y = 0; y <= height; y += cellSize) {
            ctx.beginPath();
            ctx.arc(x, y, 1, 0, Math.PI * 2);
            ctx.fill();
          }
        }
      } else {
        ctx.beginPath();
        for (let x = 0; x <= width; x += cellSize) {
          ctx.moveTo(x + 0.5, 0);
          ctx.lineTo(x + 0.5, height);
        }
        for (let y = 0; y <= height; y += cellSize) {
          ctx.moveTo(0, y + 0.5);
          ctx.lineTo(width, y + 0.5);
        }
        ctx.stroke();
      }
      ctx.restore();
    }

    function drawSpotlight() {
      if (!pointer.active || spotlight <= 0) return;
      const glowRadius = Math.max(radius * 2.2, 1);
      const gradient = ctx.createRadialGradient(
        pointer.x,
        pointer.y,
        0,
        pointer.x,
        pointer.y,
        glowRadius,
      );
      gradient.addColorStop(0, color);
      gradient.addColorStop(0.45, color);
      gradient.addColorStop(1, 'transparent');
      ctx.save();
      ctx.globalAlpha = spotlight * 0.16;
      ctx.fillStyle = gradient;
      ctx.fillRect(0, 0, width, height);
      ctx.restore();
    }

    function drawCells() {
      if (fillOpacity <= 0) return;
      const inset = Math.min(2, cellSize / 8);
      const size = cellSize - inset * 2;
      if (size <= 0) return;
      ctx.save();
      ctx.fillStyle = color;
      for (const [key, cell] of cells) {
        const alpha = fillOpacity * clamp01(cell.level);
        if (alpha <= 0.001) continue;
        const [col, row] = key.split(',').map(Number);
        const x = col * cellSize + inset;
        const y = row * cellSize + inset;
        ctx.globalAlpha = alpha;
        if (typeof ctx.roundRect === 'function') {
          ctx.beginPath();
          ctx.roundRect(x, y, size, size, Math.min(6, size / 4));
          ctx.fill();
        } else {
          ctx.fillRect(x, y, size, size);
        }
      }
      ctx.restore();
    }

    function targetFor(col, row, time) {
      const cx = col * cellSize + cellSize / 2;
      const cy = row * cellSize + cellSize / 2;
      const dist = Math.hypot(cx - pointer.x, cy - pointer.y);
      let target = 0;

      if (pointer.active) {
        const falloff = clamp01(1 - dist / Math.max(radius, 1));
        if (highlight === 'area') target = falloff * falloff;
        else if (highlight === 'cell') target = dist < cellSize * 0.8 ? 1 : 0;
        else if (highlight === 'cross') {
          const pointerCol = Math.floor(pointer.x / cellSize);
          const pointerRow = Math.floor(pointer.y / cellSize);
          target = col === pointerCol || row === pointerRow ? Math.max(0.3, falloff) : 0;
        }
      }

      for (const pulse of pulses) {
        const progress = (time - pulse.start) / pulse.duration;
        if (progress < 0 || progress > 1) continue;
        const ring = progress * radius * 2.4;
        const ringWidth = Math.max(24, radius * 0.3);
        const ringValue = clamp01(1 - Math.abs(dist - ring) / ringWidth) * (1 - progress);
        if (ringValue > target) target = ringValue;
      }

      return target;
    }

    function updateCells(time) {
      const cols = Math.ceil(width / cellSize);
      const rows = Math.ceil(height / cellSize);
      for (let row = 0; row < rows; row += 1) {
        for (let col = 0; col < cols; col += 1) {
          const key = `${col},${row}`;
          const target = targetFor(col, row, time);
          const cell = cells.get(key);
          if (target > 0.002) {
            const next = cell || { level: 0, peak: 0, lastSeen: time };
            next.level = Math.max(next.level, target);
            next.peak = next.level;
            next.lastSeen = time;
            cells.set(key, next);
          } else if (cell) {
            const elapsed = time - cell.lastSeen;
            if (elapsed > holdTime) {
              const fade = clamp01((elapsed - holdTime) / Math.max(fadeDuration, 1));
              cell.level = cell.peak * (1 - fade);
              if (cell.level <= 0.004) cells.delete(key);
            }
          }
        }
      }
    }

    function draw() {
      ctx.clearRect(0, 0, width, height);
      drawGrid();
      drawSpotlight();
      drawCells();
    }

    function frame(time) {
      for (let index = pulses.length - 1; index >= 0; index -= 1) {
        if (time - pulses[index].start > pulses[index].duration) pulses.splice(index, 1);
      }
      updateCells(time);
      draw();
      const pointerActive = pointer.active && time - pointer.lastMove < 260;
      if (cells.size > 0 || pulses.length > 0 || pointerActive) {
        rafId = requestAnimationFrame(frame);
      } else {
        running = false;
        rafId = 0;
      }
    }

    function start() {
      if (reducedMotion || running) return;
      running = true;
      rafId = requestAnimationFrame(frame);
    }

    function setPointer(clientX, clientY) {
      const rect = wrap.getBoundingClientRect();
      const x = clientX - rect.left;
      const y = clientY - rect.top;
      const inside = x >= 0 && y >= 0 && x <= rect.width && y <= rect.height;
      if (!inside) {
        if (pointer.active) {
          pointer.active = false;
          start();
        }
        return;
      }
      pointer.x = x;
      pointer.y = y;
      pointer.active = true;
      pointer.lastMove = performance.now();
      start();
    }

    function handlePointerMove(event) {
      lastClientX = event.clientX;
      lastClientY = event.clientY;
      hasLastClient = true;
      setPointer(event.clientX, event.clientY);
    }

    function handleScroll() {
      if (hasLastClient) setPointer(lastClientX, lastClientY);
    }

    function handlePointerDown(event) {
      if (!clickPulse) return;
      const rect = wrap.getBoundingClientRect();
      const x = event.clientX - rect.left;
      const y = event.clientY - rect.top;
      if (x < 0 || y < 0 || x > rect.width || y > rect.height) return;
      pulses.push({
        x,
        y,
        start: performance.now(),
        duration: Math.max(520, fadeDuration + 180),
      });
      start();
    }

    function handlePointerOut(event) {
      if (event.relatedTarget) return;
      pointer.active = false;
      start();
    }

    function handleBlur() {
      pointer.active = false;
      start();
    }

    const observer = new ResizeObserver(() => {
      resize();
      if (reducedMotion) {
        ctx.clearRect(0, 0, width, height);
        drawGrid();
      } else {
        start();
      }
    });
    observer.observe(wrap);

    resize();

    if (reducedMotion) {
      ctx.clearRect(0, 0, width, height);
      drawGrid();
    } else {
      window.addEventListener('pointermove', handlePointerMove, { passive: true });
      window.addEventListener('pointerdown', handlePointerDown, { passive: true });
      window.addEventListener('scroll', handleScroll, { capture: true, passive: true });
      document.addEventListener('pointerout', handlePointerOut);
      window.addEventListener('blur', handleBlur);
    }

    return () => {
      observer.disconnect();
      if (rafId) cancelAnimationFrame(rafId);
      window.removeEventListener('pointermove', handlePointerMove);
      window.removeEventListener('pointerdown', handlePointerDown);
      window.removeEventListener('scroll', handleScroll, { capture: true });
      document.removeEventListener('pointerout', handlePointerOut);
      window.removeEventListener('blur', handleBlur);
    };
  }, [
    cellSize,
    color,
    highlight,
    gridStyle,
    radius,
    holdTime,
    fadeDuration,
    fillOpacity,
    gridOpacity,
    spotlight,
    clickPulse,
  ]);

  return (
    <div
      ref={wrapRef}
      aria-hidden={children ? undefined : 'true'}
      className={`cursor-grid${className ? ` ${className}` : ''}`}
      {...rest}
    >
      <canvas ref={canvasRef} className="cursor-grid__canvas" aria-hidden="true" />
      {children ? <div className="cursor-grid__content">{children}</div> : null}
    </div>
  );
};

export default CursorGrid;
