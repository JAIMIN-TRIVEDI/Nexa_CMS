
import { z } from "zod";

export const contactSchema = z.object({
  name: z
    .string()
    .trim()
    .min(2, "Name must contain at least 2 characters.")
    .max(100, "Name cannot exceed 100 characters."),

  email: z
    .string()
    .trim()
    .email("Please enter a valid email address.")
    .max(254, "Email address is too long."),

  subject: z
    .string()
    .trim()
    .pipe(
      z.enum(
        ["web-development", "ui-ux-design", "digital-strategy", "other"],
        {
          error: "Please select a service.",
        }
      )
    ),

  message: z
    .string()
    .trim()
    .min(10, "Message must contain at least 10 characters.")
    .max(3000, "Message cannot exceed 3000 characters."),
});

export type ContactFormInput = z.input<typeof contactSchema>;
export type ContactFormData = z.output<typeof contactSchema>;
