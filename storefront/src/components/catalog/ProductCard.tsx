import Image from "next/image";
import Link from "next/link";
import type { ProductCard as Card } from "@/lib/types";
import { mediaUrl } from "@/lib/format";
import { Price } from "@/components/ui/Price";

const SIZES = "(min-width: 1280px) 22vw, (min-width: 768px) 30vw, 46vw";

export function ProductCard({
  product,
  priority = false,
  headingLevel = 3,
  sizes = SIZES,
}: {
  product: Card;
  priority?: boolean;
  headingLevel?: 2 | 3;
  sizes?: string;
}) {
  const Heading = headingLevel === 2 ? "h2" : "h3";
  const discount = product.price?.discount_percent;
  const swatches = (product.swatches ?? []).slice(0, 5);

  return (
    <article className="group relative">
      <div className="card-media relative aspect-[4/5] overflow-hidden rounded-[var(--radius)] bg-subtle">
        {product.image ? (
          <Image src={mediaUrl(product.image.path)} alt={product.image.alt} fill sizes={sizes} priority={priority} className="main-img object-cover" />
        ) : (
          <div className="flex h-full items-center justify-center text-sm text-muted">Sin imagen</div>
        )}
        {product.hover_image && (
          <Image src={mediaUrl(product.hover_image.path)} alt="" fill sizes={sizes} className="hover-img object-cover" />
        )}
        <span aria-hidden className="card-cta absolute inset-x-3 bottom-3 rounded-full bg-pop-1 py-3 text-center text-sm font-semibold text-ink">
          Ver producto
        </span>
        <div className="absolute left-3 top-3 flex items-start gap-1.5 text-xs font-semibold">
          {discount ? <span className="rounded-full bg-sale px-2.5 py-1 text-bg">−{discount}%</span> : null}
          {product.in_stock === false ? (
            <span className="rounded-full bg-fg px-2.5 py-1 text-bg">Agotado</span>
          ) : (
            product.is_new && !discount && <span className="rounded-full bg-surface px-2.5 py-1 text-fg">Nuevo</span>
          )}
        </div>
      </div>
      <div className="mt-3.5 flex flex-col gap-1">
        <Heading className="text-[0.95rem] font-medium leading-snug">
          <Link href={`/producto/${product.slug}`} className="underline-offset-4 after:absolute after:inset-0 after:rounded-[var(--radius)] group-hover:underline">
            {product.name}
          </Link>
        </Heading>
        <Price price={product.price} />
        {swatches.length > 1 && (
          <ul className="mt-1.5 flex gap-1.5" aria-label={`${(product.swatches ?? []).length} colores`}>
            {swatches.map((s) => (
              <li key={s.label} title={s.label} className="h-3.5 w-3.5 rounded-full ring-1 ring-inset ring-black/15" style={{ background: s.color_hex }}>
                <span className="sr-only">{s.label}</span>
              </li>
            ))}
          </ul>
        )}
      </div>
    </article>
  );
}

export function ProductGrid({
  products,
  priorityCount = 0,
  headingLevel = 3,
}: {
  products: Card[];
  priorityCount?: number;
  headingLevel?: 2 | 3;
}) {
  return (
    <ul className="grid grid-cols-2 gap-x-3 gap-y-9 md:grid-cols-3 md:gap-x-5 md:gap-y-12 xl:grid-cols-4">
      {products.map((p, i) => (
        // Las primeras tarjetas (las de arriba) se pintan de inmediato: no esperan al JavaScript (LCP)
        <li
          key={p.id}
          data-reveal={i < priorityCount ? undefined : ""}
          style={{ "--reveal-delay": `${(i % 4) * 70}ms` } as React.CSSProperties}
        >
          <ProductCard product={p} priority={i < priorityCount} headingLevel={headingLevel} />
        </li>
      ))}
    </ul>
  );
}
