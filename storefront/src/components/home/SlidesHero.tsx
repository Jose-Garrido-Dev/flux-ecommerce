"use client";

import Image from "next/image";
import { useRef, useState } from "react";
import type { Slide } from "@/lib/types";
import { mediaUrl } from "@/lib/format";
import { Container } from "@/components/ui/Container";
import { CmsLink } from "@/components/cms/CmsLink";
import { AnimatedHeadline } from "./AnimatedHeadline";

/**
 * Portada animada: diapositivas a todo color con un producto grande. Sirve para cualquier rubro.
 * El avance automático lo marca la animación de la barra (CSS): al terminar, pasa a la siguiente.
 * Se detiene con el botón, al pasar el mouse o el foco, y no corre con movimiento reducido.
 */
export function SlidesHero({ slides, first = true, h1 = true }: { slides: Slide[]; first?: boolean; h1?: boolean }) {
  const [active, setActive] = useState(0);
  const [previous, setPrevious] = useState(-1);
  const [paused, setPaused] = useState(false);
  const touch = useRef<number | null>(null);
  const many = slides.length > 1;

  const go = (to: number) => {
    const next = (to + slides.length) % slides.length;
    if (next === active) return;
    setPrevious(active);
    setActive(next);
  };

  return (
    <section
      {...(first ? { "data-hero-overlay": "light" } : {})}
      {...(many ? { "aria-roledescription": "carrusel" } : {})}
      aria-label="Destacados"
      data-paused={paused || undefined}
      className="stage relative isolate overflow-hidden text-ink"
      style={{ "--stage": `var(--color-pop-${tone(slides[active], active)})` } as React.CSSProperties}
      onTouchStart={(e) => (touch.current = e.touches[0].clientX)}
      onTouchEnd={(e) => {
        const dx = touch.current === null ? 0 : e.changedTouches[0].clientX - touch.current;
        touch.current = null;
        if (many && Math.abs(dx) > 50) go(active + (dx < 0 ? 1 : -1));
      }}
    >
      <div aria-hidden className="stage-shape" data-shape={active % 3} />
      <div className="grid">
        {slides.map((s, i) => {
          const Title = h1 && i === 0 ? "h1" : "h2";
          const state = i === active ? "active" : i === previous ? "past" : "idle";
          return (
            <div key={i} className="slide col-start-1 row-start-1" data-state={state} inert={i !== active} {...(many ? { role: "group", "aria-roledescription": "diapositiva", "aria-label": `${i + 1} de ${slides.length}` } : {})}>
              <Container
                className={`flex h-full min-h-[min(92svh,46rem)] flex-col gap-6 pb-24 sm:pb-28 lg:grid lg:min-h-[min(94svh,58rem)] lg:grid-cols-[1.05fr_1fr] lg:items-center lg:gap-10 lg:pb-24 ${first ? "pt-28 lg:pt-28" : "pt-14"}`}
              >
                <div className="relative z-10">
                  <Title className="max-w-[12ch] font-display title-hero">
                    <AnimatedHeadline text={s.title} />
                  </Title>
                  {s.subtitle && <p className="slide-text mt-5 max-w-md text-lg leading-snug sm:text-xl lg:mt-7">{s.subtitle}</p>}
                  {s.button_label && s.button_link && (
                    <CmsLink href={s.button_link} className="slide-text slide-cta mt-7 inline-flex h-14 items-center rounded-full bg-ink px-9 text-base font-semibold text-white lg:mt-9">
                      {s.button_label}
                    </CmsLink>
                  )}
                </div>
                <div className="slide-media relative min-h-[17rem] flex-1 lg:h-[min(66svh,40rem)]">
                  {s.image_style === "cutout" ? (
                    <div className="float absolute inset-0">
                      <Image src={mediaUrl(s.image.path)} alt={s.image.alt} fill priority={first && i === 0} sizes="(min-width: 1024px) 46vw, 90vw" className="object-contain" />
                    </div>
                  ) : (
                    <div className="absolute inset-y-0 left-1/2 aspect-[4/5] max-w-full -translate-x-1/2 rotate-3 overflow-hidden rounded-[calc(var(--radius)*1.6)] bg-white shadow-[var(--shadow-float)]">
                      <Image src={mediaUrl(s.image.path)} alt={s.image.alt} fill priority={first && i === 0} sizes="(min-width: 1024px) 34rem, 80vw" className="object-cover" />
                    </div>
                  )}
                </div>
              </Container>
            </div>
          );
        })}
      </div>

      {many && (
        <Container className="absolute inset-x-0 bottom-6 z-10 flex items-center gap-1 lg:bottom-8">
          <button
            type="button"
            onClick={() => setPaused(!paused)}
            className="mr-2 flex h-11 w-11 items-center justify-center rounded-full bg-ink text-white transition-transform active:scale-90"
            aria-label={paused ? "Reanudar el cambio automático" : "Pausar el cambio automático"}
          >
            <svg aria-hidden width="16" height="16" viewBox="0 0 24 24" fill="currentColor">
              {paused ? <path d="M7 4l13 8-13 8z" /> : <path d="M6 4h4v16H6zM14 4h4v16h-4z" />}
            </svg>
          </button>
          {slides.map((s, i) => (
            <button key={i} type="button" onClick={() => go(i)} aria-label={`Ver ${i + 1}: ${s.title}`} aria-current={i === active || undefined} className="group flex h-11 items-center px-1">
              <span className={`block h-1.5 overflow-hidden rounded-full bg-ink/25 transition-[width] duration-500 group-hover:bg-ink/45 ${i === active ? "w-16" : "w-6"}`}>
                {i === active && <span className="stage-progress block h-full origin-left rounded-full bg-ink" onAnimationEnd={() => go(active + 1)} />}
              </span>
            </button>
          ))}
        </Container>
      )}
    </section>
  );
}

const tone = (s: Slide, i: number) => (/^[1-4]$/.test(s.color ?? "") ? s.color : (i % 4) + 1);
