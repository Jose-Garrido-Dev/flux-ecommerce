import type { ProductCard } from "@/lib/types";
import { productSlides } from "@/lib/slides";
import { Container } from "@/components/ui/Container";
import { CmsLink } from "@/components/cms/CmsLink";
import { AnimatedHeadline } from "./AnimatedHeadline";
import { SlidesHero } from "./SlidesHero";

/** Portada sin foto propia: productos reales del catálogo sobre los colores vivos del tema. */
export function Hero({
  title,
  subtitle = null,
  products,
  cta = { label: "Ver catálogo", href: "/catalogo" },
  first = true,
  as: Title = "h1",
}: {
  title: string;
  subtitle?: string | null;
  products: ProductCard[];
  cta?: { label: string; href: string } | null;
  first?: boolean;
  as?: "h1" | "h2";
}) {
  const slides = productSlides(products, { title, subtitle, cta });
  if (slides.length > 0) return <SlidesHero slides={slides} first={first} h1={Title === "h1"} />;

  return (
    <section className="bg-field text-field-fg">
      <Container className="py-20 lg:py-32">
        <Title className="max-w-[14ch] font-display title-hero">
          <AnimatedHeadline text={title} />
        </Title>
        {subtitle && <p className="fade-up mt-6 max-w-lg text-lg text-field-muted sm:text-xl">{subtitle}</p>}
        {cta && (
          <CmsLink href={cta.href} className="fade-up mt-9 inline-flex h-14 items-center rounded-full bg-field-fg px-9 text-base font-semibold text-field transition-opacity hover:opacity-85">
            {cta.label}
          </CmsLink>
        )}
      </Container>
    </section>
  );
}
