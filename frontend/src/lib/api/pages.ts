
import { z } from "zod";
import { apiConfig } from "./config";

// Shared section fields
const baseSection = {
    id: z.string(),
    visible: z.boolean(),
    order: z.number().int(),
};

const itemSchema = z.object({
    title: z.string(),
    description: z.string(),
}).strict();

const compactServiceItemSchema = z.object({
    title: z.string(),
    description: z.string(),
}).strict();

const expandedServiceItemSchema = z.object({
    title: z.string(),
    subtitle: z.string(),
    description: z.string(),
    capabilities: z.array(z.string()).min(1).max(20),
}).strict();

const serviceItemSchema = z.union([
    compactServiceItemSchema,
    expandedServiceItemSchema,
]);
// Individual section schemas
const heroSchema = z.object({
    ...baseSection,
    type: z.literal("hero"),
    data: z.object({
        heading: z.string(),
        eyebrow: z.string().optional(),
        description: z.string().optional(),
    }).strict(),
}).strict();

const introSchema = z.object({
    ...baseSection,
    type: z.literal("intro"),
    data: z.object({
        heading: z.string(),
        body: z.string(),
    }).strict(),
}).strict();

const storySchema = z.object({
    ...baseSection,
    type: z.literal("story"),
    data: z.object({
        heading: z.string(),
        body: z.string(),
    }).strict(),
}).strict();

const servicesSchema = z.object({
    ...baseSection,
    type: z.literal("services"),
    data: z.object({
        heading: z.string().optional(),
        items: z.array(serviceItemSchema),
    }).strict(),
}).strict();

const valuesSchema = z.object({
    ...baseSection,
    type: z.literal("values"),
    data: z.object({
        heading: z.string().optional(),
        items: z.array(itemSchema),
    }).strict(),
}).strict();

const ctaSchema = z.object({
    ...baseSection,
    type: z.literal("cta"),
    data: z.object({
        heading: z.string(),
        description: z.string(),
        buttonLabel: z.string(),
        buttonUrl: z.string(),
    }).strict(),
}).strict();

const contactDetailsSchema = z.object({
    ...baseSection,
    type: z.literal("contact_details"),
    data: z.object({
        email: z.string().email(),
        location: z.string(),
        phone: z.string().optional(),
    }).strict(),
}).strict();

// Supported section types
export const pageSectionSchema = z.discriminatedUnion("type", [
    heroSchema,
    introSchema,
    storySchema,
    servicesSchema,
    valuesSchema,
    ctaSchema,
    contactDetailsSchema,
]);

export type PageSection = z.infer<typeof pageSectionSchema>;

// WordPress public page response
const wordpressPageResponseSchema = z.object({
    success: z.literal(true),
    page: z.object({
        id: z.number().int(),
        slug: z.string(),
        title: z.string(),
        schemaVersion: z.number().int(),
        sections: z.array(pageSectionSchema),
    }).strict(),
}).strict();

export type NexaPage = z.infer<
    typeof wordpressPageResponseSchema
>["page"];

// API error
export class WordPressAPIError extends Error {
    constructor(
        message: string,
        public readonly status?: number,
    ) {
        super(message);
        this.name = "WordPressAPIError";
    }
}

// Retrieve one published page from WordPress
export async function getPageBySlug(
    slug: string,
): Promise<NexaPage | null> {
    const endpoint =
        `${apiConfig.wordpressUrl}/?rest_route=/nexa/v1/pages/${encodeURIComponent(slug)}`;

    let response: Response;

    try {
        response = await fetch(endpoint, {
            method: "GET",
            headers: {
                Accept: "application/json",
            },
            cache: "no-store",
            signal: AbortSignal.timeout(10000),
        });
    } catch {
        throw new WordPressAPIError(
            "Unable to connect to the WordPress content service.",
        );
    }

    if (response.status === 404) {
        return null;
    }

    if (!response.ok) {
        throw new WordPressAPIError(
            "WordPress returned an unsuccessful response.",
            response.status,
        );
    }

    let payload: unknown;

    try {
        payload = await response.json();
    } catch {
        throw new WordPressAPIError(
            "WordPress returned an invalid JSON response.",
            response.status,
        );
    }

    const parsed = wordpressPageResponseSchema.safeParse(payload);

    if (!parsed.success) {
        throw new WordPressAPIError(
            "WordPress returned content that does not match the expected page schema.",
        );
    }

    return parsed.data.page;
}
