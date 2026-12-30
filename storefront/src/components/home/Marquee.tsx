import Link from "next/link";

/** Cinta con nombres (marcas, categorías) en movimiento continuo. */
export function Marquee({ items }: { items: { label: string; href: string }[] }) {
  if (items.length === 0) return null;
  const loop = Array.from({ length: Math.max(2, Math.ceil(10 / items.length)) }, () => items).flat();

  return (
    <div className="marquee-wrap relative overflow-hidden py-2 [mask-image:linear-gradient(90deg,transparent,#000_8%,#000_92%,transparent)]">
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
                <span className="h-2.5 w-2.5 rounded-full bg-sale" />
              </Link>
            ))}
          </div>
        ))}
      </div>
    </div>
  );
}
