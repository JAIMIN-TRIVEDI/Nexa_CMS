
"use client";

import { useState } from "react";
import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";

import {
  contactSchema,
  type ContactFormInput,
  type ContactFormData,
} from "@/lib/validations/contact";


type ApiResponse = {
  success: boolean;
  message: string;
  submissionId?: string;
  errors?: Partial<Record<keyof ContactFormData, string[]>>;
};

export default function ContactForm() {
  const [successMessage, setSuccessMessage] = useState("");
  const [apiError, setApiError] = useState("");

  const {
    register,
    handleSubmit,
    formState: { errors, isSubmitting },
    reset,
  } = useForm<ContactFormInput, unknown, ContactFormData>({
    resolver: zodResolver(contactSchema),
    defaultValues: {
      name: "",
      email: "",
      subject: "",
      message: "",
    },
  });

  async function onSubmit(data: ContactFormData) {
    setApiError("");
    setSuccessMessage("");

    try {
      const response = await fetch("/api/contact", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
        },
        body: JSON.stringify(data),
      });

      const result: ApiResponse = await response.json();

      if (!response.ok || !result.success) {
        if (result.errors) {
          const firstError = Object.values(result.errors)
            .flat()
            .find((error): error is string => Boolean(error));

          setApiError(firstError ?? result.message);
        } else {
          setApiError(result.message || "Something went wrong. Please try again.");
        }

        return;
      }

      setSuccessMessage(
        "Thank you! Your message has been submitted successfully."
      );

      reset();
    } catch {
      setApiError(
        "We couldn't connect to the contact service. Please try again."
      );
    }
  }

  const inputClass =
    "w-full rounded-xl border border-neutral-200 bg-[#faf9f6] px-4 py-4 text-sm outline-none transition placeholder:text-neutral-400 focus:border-violet-600";

  const errorClass = "mt-2 text-sm text-red-600";

  if (successMessage) {
    return (
      <div
        role="status"
        className="rounded-3xl border border-violet-200 bg-white p-10"
      >
        <div className="text-3xl text-violet-600" aria-hidden="true">
          ✓
        </div>

        <h2 className="mt-5 text-2xl font-semibold">
          Message received!
        </h2>

        <p className="mt-3 text-sm leading-7 text-neutral-500">
          {successMessage}
        </p>

        <button
          type="button"
          onClick={() => setSuccessMessage("")}
          className="mt-7 rounded-full bg-neutral-950 px-6 py-3 text-sm font-semibold text-white transition hover:bg-violet-700"
        >
          Send another message
        </button>
      </div>
    );
  }

  return (
    <form
      onSubmit={handleSubmit(onSubmit)}
      noValidate
      className="space-y-7"
    >
      <div className="grid gap-7 sm:grid-cols-2">
        <div>
          <label htmlFor="name" className="mb-3 block text-sm font-medium">
            Your name *
          </label>

          <input
            id="name"
            type="text"
            autoComplete="name"
            placeholder="John Smith"
            aria-invalid={!!errors.name}
            aria-describedby={errors.name ? "name-error" : undefined}
            className={inputClass}
            {...register("name")}
          />

          {errors.name && (
            <p id="name-error" className={errorClass}>
              {errors.name.message}
            </p>
          )}
        </div>

        <div>
          <label htmlFor="email" className="mb-3 block text-sm font-medium">
            Email address *
          </label>

          <input
            id="email"
            type="email"
            autoComplete="email"
            placeholder="john@example.com"
            aria-invalid={!!errors.email}
            aria-describedby={errors.email ? "email-error" : undefined}
            className={inputClass}
            {...register("email")}
          />

          {errors.email && (
            <p id="email-error" className={errorClass}>
              {errors.email.message}
            </p>
          )}
        </div>
      </div>

      <div>
        <label htmlFor="subject" className="mb-3 block text-sm font-medium">
          What do you need help with? *
        </label>

        <select
          id="subject"
          aria-invalid={!!errors.subject}
          aria-describedby={errors.subject ? "subject-error" : undefined}
          className={inputClass}
          {...register("subject")}
        >
          <option value="">Select a service</option>
          <option value="web-development">Web Development</option>
          <option value="ui-ux-design">UI/UX Design</option>
          <option value="digital-strategy">Digital Strategy</option>
          <option value="other">Something else</option>
        </select>

        {errors.subject && (
          <p id="subject-error" className={errorClass}>
            {errors.subject.message}
          </p>
        )}
      </div>

      <div>
        <label htmlFor="message" className="mb-3 block text-sm font-medium">
          Tell us about your project *
        </label>

        <textarea
          id="message"
          rows={5}
          placeholder="Tell us what you have in mind..."
          aria-invalid={!!errors.message}
          aria-describedby={errors.message ? "message-error" : undefined}
          className={`${inputClass} resize-y`}
          {...register("message")}
        />

        {errors.message && (
          <p id="message-error" className={errorClass}>
            {errors.message.message}
          </p>
        )}
      </div>

      {apiError && (
        <p role="alert" className="text-sm text-red-600">
          {apiError}
        </p>
      )}

      <button
        type="submit"
        disabled={isSubmitting}
        className="rounded-full bg-neutral-950 px-8 py-4 text-sm font-semibold text-white transition hover:bg-violet-700 disabled:cursor-not-allowed disabled:opacity-60"
      >
        {isSubmitting ? "Sending..." : "Send message ↗"}
      </button>
    </form>
  );
}
