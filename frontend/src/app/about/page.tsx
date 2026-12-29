
import type { Metadata } from "next";
import { Suspense } from "react";
import Link from "next/link";
import { notFound } from "next/navigation";

import {
  getPageBySlug,
  type PageSection,
} from "@/lib/api/pages";

export const metadata: Metadata = {
  title: "About",
  description:
    "Learn about Nexa Studio, our approach, and the people behind our digital experiences.",
};

async function AboutPageContent() {
  const page = await getPageBySlug("about");

  if (!page) {
    notFound();
  }

  const hero = page.sections.find(
    (section): section is Extract<PageSection, { type: "hero" }> =>
      section.type === "hero" && section.visible
  );

  const story = page.sections.find(
    (section): section is Extract<PageSection, { type: "story" }> =>
      section.type === "story" && section.visible
  );

  const values = page.sections.find(
    (section): section is Extract<PageSection, { type: "values" }> =>
      section.type === "values" && section.visible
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

      {/* Our story */}
      {story && (
        <section className="bg-white py-24 lg:py-32">
          <div className="mx-auto grid max-w-7xl gap-12 px-6 lg:grid-cols-2 lg:px-10">
            <div>
              <p className="text-sm font-semibold uppercase tracking-widest text-violet-700">
                Our story
              </p>

              <h2 className="mt-6 text-4xl font-semibold leading-tight tracking-tight lg:text-5xl">
                {story.data.heading}
              </h2>
            </div>

            <div className="space-y-6 text-base leading-8 text-neutral-500">
              {story.data.body.split(/\n\s*\n/).map((paragraph, index) => (
                <p key={index}>{paragraph}</p>
              ))}
            </div>
          </div>
        </section>
      )}

      {/* Values */}
      {values && (
        <section className="mx-auto max-w-7xl px-6 py-24 lg:px-10 lg:py-32">
          <p className="text-sm font-semibold uppercase tracking-widest text-violet-700">
            {values.data.heading ?? "What guides us"}
          </p>

          <h2 className="mt-5 max-w-2xl text-4xl font-semibold tracking-tight lg:text-5xl">
            The principles behind our work.
          </h2>

          <div className="mt-14 grid gap-6 md:grid-cols-3">
            {values.data.items.map((value, index) => (
              <article
                key={`${value.title}-${index}`}
                className="rounded-2xl border border-neutral-200 bg-white p-8"
              >
                <span className="text-sm font-semibold text-violet-600">
                  {String(index + 1).padStart(2, "0")}
                </span>

                <h3 className="mt-12 text-2xl font-semibold">
                  {value.title}
                </h3>

                <p className="mt-4 text-sm leading-7 text-neutral-500">
                  {value.description}
                </p>
              </article>
            ))}
          </div>
        </section>
      )}

      {/* CTA */}
      {cta && (
        <section className="bg-violet-700 px-6 py-24 text-white lg:py-32">
          <div className="mx-auto max-w-7xl">
            <h2 className="max-w-3xl text-4xl font-semibold leading-tight tracking-tight lg:text-6xl">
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

function AboutPageFallback() {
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

export default function AboutPage() {
  return (
    <Suspense fallback={<AboutPageFallback />}>
      <AboutPageContent />
    </Suspense>
  );
}
