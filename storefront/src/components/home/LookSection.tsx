import Image from "next/image";
import Link from "next/link";
import type { Image as ImageT, ProductCard } from "@/lib/types";
import { mediaUrl } from "@/lib/format";
import { Price } from "@/components/ui/Price";
import { Container } from "@/components/ui/Container";

/** "Compra el conjunto": una foto grande y los productos que aparecen en ella. */
export function LookSection({ title, text, image, products, side }: { title: string; text: string | null; image: ImageT; products: ProductCard[]; side: "left" | "right" }) {
  return (
    <Container className="grid items-stretch gap-8 lg:grid-cols-12 lg:gap-14">
      <div className={`relative aspect-square overflow-hidden rounded-[var(--radius)] bg-subtle sm:aspect-[4/3] lg:col-span-7 lg:aspect-auto lg:min-h-[42rem] ${side === "right" ? "lg:order-2" : ""}`}>
        <Image src={mediaUrl(image.path)} alt={image.alt} fill sizes="(min-width: 1024px) 60vw, 100vw" className="drift object-cover" />
      </div>
      <div className="flex flex-col justify-center lg:col-span-5">
        <div data-reveal>
          <h2 className="font-display title-2">{title}</h2>
          {text && <p className="mt-4 max-w-md text-lg leading-snug text-muted">{text}</p>}
        </div>
        <ul className="mt-8 divide-y divide-border border-y border-border">
          {products.map((p) => (
            <li key={p.id}>
              <Link href={`/producto/${p.slug}`} className="group flex items-center gap-5 rounded-[var(--radius-sm)] py-4 transition-[padding,background-color] duration-[var(--motion)] ease-[var(--ease-out)] hover:bg-subtle hover:px-4">
                <span className="relative h-24 w-20 shrink-0 overflow-hidden rounded-[var(--radius-sm)] bg-subtle">
                  {p.image && <Image src={mediaUrl(p.image.path)} alt="" fill sizes="5rem" className="object-cover" />}
                </span>
                <span className="min-w-0 flex-1">
                  <span className="block font-medium underline-offset-4 group-hover:underline">{p.name}</span>
                  <span className="mt-1 block">
                    <Price price={p.price} />
                  </span>
                </span>
                <svg aria-hidden width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" className="shrink-0 text-muted transition-transform duration-[var(--motion)] ease-[var(--ease-out)] group-hover:translate-x-1 group-hover:text-fg">
                  <path d="M9 6l6 6-6 6" />
                </svg>
              </Link>
            </li>
          ))}
        </ul>
      </div>
    </Container>
  );
}
