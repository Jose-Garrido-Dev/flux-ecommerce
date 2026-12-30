import Image from "next/image";
import Link from "next/link";
import type { HomeData } from "@/lib/types";
import { mediaUrl } from "@/lib/format";

/** Ancho de cada tarjeta (de 12 columnas) según cuántas categorías hay, para que las filas siempre calcen. */
const SPANS: Record<number, number[]> = {
  1: [12],
  2: [7, 5],
  3: [6, 3, 3],
  4: [7, 5, 5, 7],
  5: [7, 5, 4, 4, 4],
  6: [5, 4, 3, 3, 4, 5],
  7: [7, 5, 4, 4, 4, 5, 7],
  8: [5, 4, 3, 3, 4, 5, 5, 7],
};
const COLS: Record<number, string> = { 3: "md:col-span-3", 4: "md:col-span-4", 5: "md:col-span-5", 6: "md:col-span-6", 7: "md:col-span-7", 12: "md:col-span-12" };

/** Mosaico de categorías. En el celular se deslizan de lado. */
export function CategoryBento({ categories }: { categories: HomeData["categories"] }) {
  const items = categories.slice(0, 8);
  const spans = SPANS[items.length] ?? [];
  return (
    <ul className="no-scrollbar -mx-4 flex snap-x snap-mandatory scroll-px-4 gap-3 overflow-x-auto px-4 sm:-mx-6 sm:scroll-px-6 sm:px-6 md:mx-0 md:grid md:grid-cols-12 md:gap-4 md:overflow-visible md:px-0">
      {items.map((c, i) => (
        <li key={c.slug} data-reveal style={{ "--reveal-delay": `${(i % 3) * 80}ms` } as React.CSSProperties} className={`w-[70%] shrink-0 snap-start md:w-auto ${COLS[spans[i]] ?? ""}`}>
          <Link href={`/categoria/${c.slug}`} className="group relative isolate flex h-[22rem] items-end overflow-hidden rounded-[var(--radius)] bg-ink text-white md:h-[clamp(20rem,33vw,30rem)]">
            {c.image && (
              <Image
                src={mediaUrl(c.image.path)}
                alt=""
                fill
                sizes={`(min-width: 768px) ${Math.round((Math.max(spans[i], 5) / 12) * 100)}vw, 90vw`}
                className="-z-10 object-cover transition-transform duration-[1.4s] ease-[var(--ease-out)] group-hover:scale-[1.05]"
              />
            )}
            <div className="absolute inset-0 -z-10 bg-gradient-to-t from-black/70 via-black/5 to-transparent" />
            <span className="p-5 font-display text-[1.6rem] sm:p-6 lg:text-[2rem]">{c.name}</span>
          </Link>
        </li>
      ))}
    </ul>
  );
}
