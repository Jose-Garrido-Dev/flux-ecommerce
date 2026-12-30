import { connection } from "next/server";
import { apiGet } from "@/lib/api";
import { getStore } from "@/lib/catalog";
import type { HomeData } from "@/lib/types";
import { Container } from "@/components/ui/Container";
import { ProductCard, ProductGrid } from "@/components/catalog/ProductCard";
import { Carousel } from "@/components/motion/Carousel";
import { Hero } from "@/components/home/Hero";
import { PhotoHero } from "@/components/home/PhotoHero";
import { CategoryBento } from "@/components/home/CategoryBento";
import { SaleSection } from "@/components/home/SaleSection";
import { SectionHeading } from "@/components/home/SectionHeading";
import { Marquee } from "@/components/home/Marquee";
import { BlockRenderer } from "@/components/cms/BlockRenderer";

async function getHome(): Promise<HomeData | null> {
  try {
    const home = await apiGet<HomeData>("/home", { tags: ["catalog", "home", "pages"], revalidate: 120 });
    // Tolera un backend sin actualizar (o una respuesta en caché anterior) que aún no envía on_sale
    return { ...home, on_sale: home.on_sale ?? [] };
  } catch {
    return null;
  }
}

/**
 * Portada. Si en el panel hay una portada publicada (Contenido → Páginas), se dibujan sus bloques;
 * si no, la portada fija con destacados, ofertas, novedades y marcas.
 */
export default async function Home() {
  // Se arma en cada visita con datos en caché: así nunca queda "congelada" una portada vacía del build
  await connection();
  const [store, home] = await Promise.all([getStore(), getHome()]);

  if (!store) {
    return (
      <Container className="py-32">
        <section role="status" className="max-w-xl">
          <h1 className="font-display title-2">Tienda en mantenimiento</h1>
          <p className="mt-4 text-muted">No pudimos conectar con el servidor de la tienda. Intenta nuevamente en unos minutos.</p>
        </section>
      </Container>
    );
  }

  if (home?.page && home.page.blocks.length > 0) {
    return <BlockRenderer blocks={home.page.blocks} />;
  }

  const empty = !home || (home.featured.length === 0 && home.newest.length === 0);
  // Sin portada armada en el panel, la foto de la primera categoría que tenga una hace de portada
  const lead = home?.categories.find((c) => c.image);
  const title = store.tagline ?? store.name;

  return (
    <>
      {lead?.image ? (
        <PhotoHero title={title} image={lead.image} cta={{ label: "Ver catálogo", href: "/catalogo" }} />
      ) : (
        <Hero title={title} products={home ? [...home.featured, ...home.newest] : []} />
      )}

      {empty ? (
        <Container className="py-24">
          <p className="text-lg text-muted">Estamos preparando el catálogo. Vuelve pronto.</p>
        </Container>
      ) : (
        <div className="space-y-20 pt-20 sm:space-y-28 sm:pt-28">
          {home!.categories.length > 0 && (
            <Container>
              <SectionHeading title="Categorías" href="/catalogo" />
              <CategoryBento categories={home!.categories} />
            </Container>
          )}

          {home!.featured.length > 0 && (
            <Container>
              <SectionHeading title="Los más elegidos" href="/catalogo" />
              <Carousel label="Productos destacados">
                {home!.featured.map((p) => (
                  <li key={p.id} className="w-[72%] shrink-0 snap-start sm:w-[44%] md:w-[31%] xl:w-[23%]">
                    <ProductCard product={p} sizes="(min-width: 1280px) 23vw, (min-width: 768px) 31vw, 72vw" />
                  </li>
                ))}
              </Carousel>
            </Container>
          )}

          {home!.on_sale.length > 0 && <SaleSection products={home!.on_sale} />}

          {home!.newest.length > 0 && (
            <Container>
              <SectionHeading title="Recién llegados" href="/catalogo?sort=newest" />
              <ProductGrid products={home!.newest} />
            </Container>
          )}

          {home!.brands.length > 0 && (
            <section>
              <h2 className="mb-6 text-center font-medium text-muted">Nuestras marcas</h2>
              <Marquee items={home!.brands.map((b) => ({ label: b.name, href: `/marca/${b.slug}` }))} />
            </section>
          )}
        </div>
      )}
    </>
  );
}
