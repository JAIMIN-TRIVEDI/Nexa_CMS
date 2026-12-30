
import { z } from "zod";

// Keep line breaks in free text. Reject malformed Unicode and binary controls.
const plainText = z.string().refine((value) => {
  for (const char of value) {
    const code = char.codePointAt(0)!;
    if ((code < 32 && ![9, 10, 13].includes(code)) || code === 127 ||
        (code >= 0xd800 && code <= 0xdfff)) return false;
  }
  return true;
}, "Please enter valid text.");

export const contactSchema = z.object({
  name: plainText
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

  message: plainText
    .trim()
    .min(10, "Message must contain at least 10 characters.")
    .max(3000, "Message cannot exceed 3000 characters."),
}).strict();

export type ContactFormInput = z.input<typeof contactSchema>;
export type ContactFormData = z.output<typeof contactSchema>;
