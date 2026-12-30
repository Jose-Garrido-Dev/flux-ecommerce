"use client";

import { useRef } from "react";

/** Carrusel horizontal con scroll nativo (táctil y teclado) y flechas para escritorio. */
export function Carousel({ label, children }: { label: string; children: React.ReactNode }) {
  const track = useRef<HTMLUListElement>(null);
  const move = (dir: 1 | -1) => {
    const el = track.current;
    if (el) el.scrollBy({ left: dir * el.clientWidth * 0.8, behavior: "smooth" });
  };
  const btn =
    "pointer-events-auto flex h-12 w-12 -translate-y-1/2 items-center justify-center rounded-full bg-surface text-fg shadow-[0_6px_20px_-6px_rgb(0_0_0/0.35)] transition-colors hover:bg-fg hover:text-bg";

  return (
    <div className="relative">
      <div className="pointer-events-none absolute inset-x-0 top-[calc((100%-5.5rem)/2)] z-10 hidden justify-between md:flex lg:-inset-x-5">
        <button type="button" onClick={() => move(-1)} className={btn} aria-label={`Anterior: ${label}`}>
          <svg aria-hidden width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8"><path d="M15 6l-6 6 6 6" /></svg>
        </button>
        <button type="button" onClick={() => move(1)} className={btn} aria-label={`Siguiente: ${label}`}>
          <svg aria-hidden width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8"><path d="M9 6l6 6-6 6" /></svg>
        </button>
      </div>
      <ul
        ref={track}
        aria-label={label}
        className="no-scrollbar -mx-4 flex snap-x snap-mandatory gap-3 overflow-x-auto scroll-px-4 px-4 pb-2 md:gap-5 sm:-mx-6 sm:scroll-px-6 sm:px-6 lg:-mx-10 lg:scroll-px-10 lg:px-10"
      >
        {children}
      </ul>
    </div>
  );
}
