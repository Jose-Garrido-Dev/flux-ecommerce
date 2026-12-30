import Link from "next/link";

const DOTS = ["bg-pop-1", "bg-pop-2", "bg-pop-3", "bg-pop-4"];

/** Cinta con nombres (marcas, categorías) en movimiento continuo; `band` la pinta sobre un color vivo. */
export function Marquee({ items, band = false }: { items: { label: string; href: string }[]; band?: boolean }) {
  if (items.length === 0) return null;
  const loop = Array.from({ length: Math.max(2, Math.ceil(10 / items.length)) }, () => items).flat();

  return (
    <div className={`marquee-wrap relative overflow-hidden ${band ? "bg-pop-1 py-7 text-ink sm:py-9" : "py-2 [mask-image:linear-gradient(90deg,transparent,#000_8%,#000_92%,transparent)]"}`}>
      <ul className="sr-only">
        {items.map((it) => (
          <li key={it.href}>
            <Link href={it.href}>{it.label}</Link>
          </li>
        ))}
      </ul>
      <div aria-hidden className="marquee" style={{ "--marquee-duration": `${loop.length * 4}s` } as React.CSSProperties}>
        {[0, 1].map((half) => (
          <div key={half} className="flex shrink-0 items-center">
            {loop.map((it, i) => (
              <Link
                key={`${half}-${i}`}
                href={it.href}
                tabIndex={-1}
                className="flex items-center gap-10 px-5 font-display title-1 transition-opacity hover:opacity-60"
              >
                <span>{it.label}</span>
                <span className={`h-3 w-3 rounded-full ${band ? "bg-ink" : DOTS[i % 4]}`} />
              </Link>
            ))}
          </div>
        ))}
      </div>
    </div>
  );
}
