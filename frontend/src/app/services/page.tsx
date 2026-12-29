
import type { Metadata } from "next";
import { Suspense } from "react";
import Link from "next/link";
import { notFound } from "next/navigation";

import {
  getPageBySlug,
  type PageSection,
} from "@/lib/api/pages";

export const metadata: Metadata = {
  title: "Services",
  description:
    "Explore Nexa Studio's web development, UI/UX design and digital strategy services.",
};

async function ServicesPageContent() {
  const page = await getPageBySlug("services");

  if (!page) {
    notFound();
  }

  const hero = page.sections.find(
    (section): section is Extract<PageSection, { type: "hero" }> =>
      section.type === "hero" && section.visible
  );

  const services = page.sections.find(
    (section): section is Extract<PageSection, { type: "services" }> =>
      section.type === "services" && section.visible
  );

  const cta = page.sections.find(
    (section): section is Extract<PageSection, { type: "cta" }> =>
      section.type === "cta" && section.visible
  );

  return (
    <>
      {/* Hero */}
      {hero && (
        <section className="mx-auto max-w-7xl px-6 pb-24 pt-28 lg:px-10 lg:pb-32 lg:pt-40">
          {hero.data.eyebrow && (
            <p className="text-sm font-semibold uppercase tracking-[0.2em] text-violet-700">
              {hero.data.eyebrow}
            </p>
          )}

          <h1 className="mt-8 max-w-5xl text-5xl font-semibold leading-[1.08] tracking-tight sm:text-6xl lg:text-8xl">
            {hero.data.heading}
          </h1>

          {hero.data.description && (
            <p className="mt-8 max-w-2xl text-lg leading-8 text-neutral-500">
              {hero.data.description}
            </p>
          )}
        </section>
      )}

      {/* Services */}
      {services && (
        <section className="bg-white py-24 lg:py-32">
          <div className="mx-auto max-w-7xl px-6 lg:px-10">
            <div className="mb-16">
              <p className="text-sm font-semibold uppercase tracking-widest text-violet-700">
                Our capabilities
              </p>

              <h2 className="mt-5 text-4xl font-semibold tracking-tight lg:text-5xl">
                {services.data.heading ?? "How we help businesses."}
              </h2>
            </div>

            <div className="divide-y divide-neutral-200">
              {services.data.items.map((service, index) => (
                <article
                  key={`${service.title}-${index}`}
                  className="grid gap-8 py-12 md:grid-cols-2 md:gap-16"
                >
                  <div>
                    <span className="text-sm font-semibold text-violet-600">
                      {String(index + 1).padStart(2, "0")}
                    </span>

                    <h3 className="mt-6 text-3xl font-semibold tracking-tight lg:text-4xl">
                      {service.title}
                    </h3>

                    {"subtitle" in service && (
                      <p className="mt-3 text-sm font-medium text-violet-700">
                        {service.subtitle}
                      </p>
                    )}

                    <p className="mt-6 max-w-lg text-base leading-8 text-neutral-500">
                      {service.description}
                    </p>
                  </div>

                  {"capabilities" in service && (
                    <div className="flex flex-col justify-center">
                      <h4 className="mb-6 text-sm font-semibold text-neutral-900">
                        What we offer
                      </h4>

                      <ul className="grid gap-4 sm:grid-cols-2">
                        {service.capabilities.map((capability) => (
                          <li
                            key={capability}
                            className="border-b border-neutral-200 pb-3 text-sm text-neutral-600"
                          >
                            {capability}
                          </li>
                        ))}
                      </ul>
                    </div>
                  )}
                </article>
              ))}
            </div>
          </div>
        </section>
      )}

      {/* CTA */}
      {cta && (
        <section className="bg-violet-700 px-6 py-24 text-white lg:py-32">
          <div className="mx-auto max-w-7xl">
            <p className="text-sm font-semibold uppercase tracking-widest text-violet-200">
              Let’s work together
            </p>

            <h2 className="mt-6 max-w-3xl text-5xl font-semibold leading-tight tracking-tight lg:text-7xl">
              {cta.data.heading}
            </h2>

            {cta.data.description && (
              <p className="mt-6 max-w-xl leading-7 text-violet-100">
                {cta.data.description}
              </p>
            )}

            <Link
              href={cta.data.buttonUrl}
              className="mt-10 inline-block rounded-full bg-white px-8 py-4 text-sm font-semibold text-violet-800 transition hover:bg-violet-100"
            >
              {cta.data.buttonLabel} ↗
            </Link>
          </div>
        </section>
      )}
    </>
  );
}

function ServicesPageFallback() {
  return (
    <main className="mx-auto min-h-[60vh] max-w-7xl px-6 py-20">
      <div className="animate-pulse space-y-6">
        <div className="h-5 w-32 rounded bg-neutral-200" />
        <div className="h-12 max-w-2xl rounded bg-neutral-200" />
        <div className="h-5 max-w-xl rounded bg-neutral-200" />
      </div>
    </main>
  );
}

export default function ServicesPage() {
  return (
    <Suspense fallback={<ServicesPageFallback />}>
      <ServicesPageContent />
    </Suspense>
  );
}
