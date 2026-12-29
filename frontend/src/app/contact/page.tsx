
import type { Metadata } from "next";
import { Suspense } from "react";
import { notFound } from "next/navigation";

import ContactForm from "@/components/ContactForm";
import {
  getPageBySlug,
  type PageSection,
} from "@/lib/api/pages";

export const metadata: Metadata = {
  title: "Contact",
  description:
    "Get in touch with Nexa Studio to discuss your next digital project.",
};

async function ContactPageContent() {
  const page = await getPageBySlug("contact");

  if (!page) {
    notFound();
  }

  const hero = page.sections.find(
    (section): section is Extract<PageSection, { type: "hero" }> =>
      section.type === "hero" && section.visible
  );

  const intro = page.sections.find(
    (section): section is Extract<PageSection, { type: "intro" }> =>
      section.type === "intro" && section.visible
  );

  const contactDetails = page.sections.find(
    (
      section
    ): section is Extract<PageSection, { type: "contact_details" }> =>
      section.type === "contact_details" && section.visible
  );

  return (
    <>
      {/* Hero */}
      {hero && (
        <section className="mx-auto max-w-7xl px-6 pb-16 pt-28 lg:px-10 lg:pt-40">
          {hero.data.eyebrow && (
            <p className="text-sm font-semibold uppercase tracking-[0.2em] text-violet-700">
              {hero.data.eyebrow}
            </p>
          )}

          <h1 className="mt-8 max-w-4xl text-5xl font-semibold leading-[1.08] tracking-tight sm:text-6xl lg:text-8xl">
            {hero.data.heading}
          </h1>

          {hero.data.description && (
            <p className="mt-8 max-w-xl text-lg leading-8 text-neutral-500">
              {hero.data.description}
            </p>
          )}
        </section>
      )}

      {/* Contact content */}
      <section className="mx-auto grid max-w-7xl gap-16 px-6 pb-28 lg:grid-cols-5 lg:px-10">
        {/* Contact information */}
        <div className="lg:col-span-2">
          {intro && (
            <>
              <h2 className="text-2xl font-semibold tracking-tight">
                {intro.data.heading}
              </h2>

              <p className="mt-5 max-w-sm text-sm leading-7 text-neutral-500">
                {intro.data.body}
              </p>
            </>
          )}

          {contactDetails && (
            <>
              <div className="mt-12">
                <p className="text-xs font-semibold uppercase tracking-widest text-neutral-400">
                  Email us
                </p>

                <a
                  href={`mailto:${contactDetails.data.email}`}
                  className="mt-3 inline-block break-all text-base font-medium text-violet-700 hover:text-violet-900"
                >
                  {contactDetails.data.email}
                </a>
              </div>

              {contactDetails.data.phone && (
                <div className="mt-10">
                  <p className="text-xs font-semibold uppercase tracking-widest text-neutral-400">
                    Call us
                  </p>

                  <a
                    href={`tel:${contactDetails.data.phone}`}
                    className="mt-3 inline-block text-base font-medium text-violet-700 hover:text-violet-900"
                  >
                    {contactDetails.data.phone}
                  </a>
                </div>
              )}

              <div className="mt-10">
                <p className="text-xs font-semibold uppercase tracking-widest text-neutral-400">
                  Our location
                </p>

                <p className="mt-3 text-base font-medium">
                  {contactDetails.data.location}
                </p>
              </div>
            </>
          )}
        </div>

        {/* Contact form */}
        <div className="rounded-3xl border border-neutral-200 bg-white p-7 md:p-10 lg:col-span-3">
          <h2 className="text-2xl font-semibold tracking-tight">
            Tell us about your project.
          </h2>

          <p className="mt-3 text-sm text-neutral-500">
            Fields marked with * are required.
          </p>

          <div className="mt-10">
            <ContactForm />
          </div>
        </div>
      </section>
    </>
  );
}

function ContactPageFallback() {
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

export default function ContactPage() {
  return (
    <Suspense fallback={<ContactPageFallback />}>
      <ContactPageContent />
    </Suspense>
  );
}
