
import Link from "next/link";
import type { PageSection } from "@/lib/api/pages";

interface PageSectionRendererProps {
  sections: PageSection[];
}

export default function PageSectionRenderer({
  sections,
}: PageSectionRendererProps) {
  return (
    <>
      {sections
        .filter((section) => section.visible)
        .map((section) => {
          switch (section.type) {
            case "hero":
              return (
                <section
                  key={section.id}
                  className="mx-auto max-w-7xl px-6 pb-24 pt-28 lg:px-10 lg:pb-36 lg:pt-40"
                >
                  <div className="max-w-4xl">
                    {section.data.eyebrow && (
                      <p className="mb-8 text-sm font-semibold uppercase tracking-[0.2em] text-violet-700">
                        {section.data.eyebrow}
                      </p>
                    )}

                    <h1 className="text-5xl font-semibold leading-[1.08] tracking-tight sm:text-6xl lg:text-8xl">
                      {section.data.heading}
                    </h1>

                    {section.data.description && (
                      <p className="mt-8 max-w-2xl text-lg leading-8 text-neutral-500">
                        {section.data.description}
                      </p>
                    )}
                  </div>
                </section>
              );

            case "intro":
              return (
                <section
                  key={section.id}
                  className="bg-white py-24 lg:py-32"
                >
                  <div className="mx-auto grid max-w-7xl gap-12 px-6 lg:grid-cols-2 lg:px-10">
                    <h2 className="text-4xl font-semibold leading-tight tracking-tight lg:text-5xl">
                      {section.data.heading}
                    </h2>

                    <p className="flex flex-col justify-center text-lg leading-8 text-neutral-500">
                      {section.data.body}
                    </p>
                  </div>
                </section>
              );

            case "story":
              return (
                <section
                  key={section.id}
                  className="bg-white py-24 lg:py-32"
                >
                  <div className="mx-auto grid max-w-7xl gap-12 px-6 lg:grid-cols-2 lg:px-10">
                    <h2 className="text-4xl font-semibold leading-tight tracking-tight lg:text-5xl">
                      {section.data.heading}
                    </h2>

                    <p className="text-base leading-8 text-neutral-500">
                      {section.data.body}
                    </p>
                  </div>
                </section>
              );

            case "services":
              return (
                <section
                  key={section.id}
                  className="mx-auto max-w-7xl px-6 py-24 lg:px-10 lg:py-32"
                >
                  {section.data.heading && (
                    <h2 className="mb-14 text-4xl font-semibold tracking-tight lg:text-5xl">
                      {section.data.heading}
                    </h2>
                  )}

                  <div className="grid gap-5 md:grid-cols-3">
                    {section.data.items.map((item, index) => (
                      <article
                        key={`${section.id}-${index}`}
                        className="rounded-2xl border border-neutral-200 bg-white p-8 transition hover:-translate-y-1 hover:border-violet-300 hover:shadow-lg"
                      >
                        <span className="text-sm font-semibold text-violet-600">
                          {String(index + 1).padStart(2, "0")}
                        </span>

                        <h3 className="mt-12 text-2xl font-semibold tracking-tight">
                          {item.title}
                        </h3>

                        {"subtitle" in item && item.subtitle && (
                        <p className="mt-3 text-sm font-medium text-violet-700">
                          {item.subtitle}
                        </p>
                      )}

                      <p className="mt-4 text-sm leading-7 text-neutral-500">
                        {item.description}
                      </p>

                      {"capabilities" in item && item.capabilities.length > 0 && (
                        <ul className="mt-6 space-y-2">
                          {item.capabilities.map((capability) => (
                            <li
                              key={capability}
                              className="border-b border-neutral-100 pb-2 text-sm text-neutral-600"
                            >
                              {capability}
                            </li>
                          ))}
                        </ul>
                      )}
                      </article>
                    ))}
                  </div>
                </section>
              );

            case "values":
              return (
                <section
                  key={section.id}
                  className="mx-auto max-w-7xl px-6 py-24 lg:px-10 lg:py-32"
                >
                  {section.data.heading && (
                    <h2 className="mb-14 text-4xl font-semibold tracking-tight lg:text-5xl">
                      {section.data.heading}
                    </h2>
                  )}

                  <div className="grid gap-6 md:grid-cols-3">
                    {section.data.items.map((item, index) => (
                      <article
                        key={`${section.id}-${index}`}
                        className="rounded-2xl border border-neutral-200 bg-white p-8"
                      >
                        <span className="text-sm font-semibold text-violet-600">
                          {String(index + 1).padStart(2, "0")}
                        </span>

                        <h3 className="mt-12 text-2xl font-semibold">
                          {item.title}
                        </h3>

                        <p className="mt-4 text-sm leading-7 text-neutral-500">
                          {item.description}
                        </p>
                      </article>
                    ))}
                  </div>
                </section>
              );

            case "cta":
              return (
                <section
                  key={section.id}
                  className="bg-violet-700 px-6 py-24 text-white lg:py-32"
                >
                  <div className="mx-auto max-w-7xl">
                    <h2 className="max-w-3xl text-5xl font-semibold leading-tight tracking-tight lg:text-7xl">
                      {section.data.heading}
                    </h2>

                    <p className="mt-6 max-w-xl leading-7 text-violet-100">
                      {section.data.description}
                    </p>

                    <Link
                      href={section.data.buttonUrl}
                      className="mt-10 inline-block rounded-full bg-white px-8 py-4 text-sm font-semibold text-violet-800 transition hover:bg-violet-100"
                    >
                      {section.data.buttonLabel}
                    </Link>
                  </div>
                </section>
              );

            case "contact_details":
              return (
                <section
                  key={section.id}
                  className="mx-auto max-w-7xl px-6 py-16 lg:px-10"
                >
                  <div className="space-y-8">
                    <div>
                      <p className="text-xs font-semibold uppercase tracking-widest text-neutral-400">
                        Email us
                      </p>
                      <a
                        href={`mailto:${section.data.email}`}
                        className="mt-3 inline-block text-base font-medium text-violet-700 hover:text-violet-900"
                      >
                        {section.data.email}
                      </a>
                    </div>

                    {section.data.phone && (
                      <div>
                        <p className="text-xs font-semibold uppercase tracking-widest text-neutral-400">
                          Call us
                        </p>
                        <a
                          href={`tel:${section.data.phone}`}
                          className="mt-3 inline-block text-base font-medium text-violet-700"
                        >
                          {section.data.phone}
                        </a>
                      </div>
                    )}

                    <div>
                      <p className="text-xs font-semibold uppercase tracking-widest text-neutral-400">
                        Our location
                      </p>
                      <p className="mt-3 text-base font-medium">
                        {section.data.location}
                      </p>
                    </div>
                  </div>
                </section>
              );
          }
        })}
    </>
  );
}
