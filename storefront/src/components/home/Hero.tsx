import Image from "next/image";
import Link from "next/link";
import type { ProductCard } from "@/lib/types";
import { formatMoney, mediaUrl } from "@/lib/format";
import { Container } from "@/components/ui/Container";
import { CmsLink } from "@/components/cms/CmsLink";
import { AnimatedHeadline } from "./AnimatedHeadline";

/** Portada sin foto propia: campo de color de la marca con dos productos reales del catálogo. */
export function Hero({
  title,
  subtitle = null,
  products,
  cta = { label: "Ver catálogo", href: "/catalogo" },
  as: Title = "h1",
}: {
  title: string;
  subtitle?: string | null;
  products: ProductCard[];
  cta?: { label: string; href: string } | null;
  as?: "h1" | "h2";
}) {
  const showcase = products.filter((p) => p.image).slice(0, 2);

  return (
    <section className="overflow-hidden bg-field text-field-fg">
      <Container className="grid items-center gap-12 py-14 lg:min-h-[min(calc(100svh-7rem),52rem)] lg:grid-cols-[1.1fr_1fr]">
        <div>
          <Title className="font-display title-1">
            <AnimatedHeadline text={title} />
          </Title>
          {subtitle && <p className="fade-up mt-6 max-w-lg text-lg text-field-muted sm:text-xl">{subtitle}</p>}
          {cta && (
            <CmsLink
              href={cta.href}
              className="fade-up mt-9 inline-flex h-14 items-center rounded-full bg-field-fg px-9 text-base font-semibold text-field transition-opacity hover:opacity-85"
            >
              {cta.label}
            </CmsLink>
          )}
        </div>
        {showcase.length > 0 && (
          <ul className="grid grid-cols-2 gap-4 sm:gap-5">
            {showcase.map((p, i) => (
              <li key={p.id} className={i === 1 ? "mt-12 sm:mt-20" : ""}>
                <Link href={`/producto/${p.slug}`} className="group block">
                  <div className="relative aspect-[4/5] overflow-hidden rounded-[var(--radius)] bg-white/10">
                    <Image src={mediaUrl(p.image!.path)} alt={p.image!.alt} fill priority={i === 0} sizes="(min-width: 1024px) 24vw, 46vw" className="object-cover transition-transform duration-[1.2s] ease-[var(--ease-out)] group-hover:scale-[1.04]" />
                  </div>
                  <p className="mt-3 flex flex-wrap justify-between gap-x-3 text-sm font-medium">
                    <span>{p.name}</span>
                    {p.price && <span className="tabular-nums">{formatMoney(p.price.amount)}</span>}
                  </p>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </Container>
    </section>
  );
}
