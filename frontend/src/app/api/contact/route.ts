
import { NextResponse } from "next/server";

import { apiConfig } from "@/lib/api/config";
import { contactSchema } from "@/lib/validations/contact";

export async function POST(request: Request) {
  try {
    const body: unknown = await request.json();

    const validation = contactSchema.safeParse(body);

    if (!validation.success) {
      return NextResponse.json(
        {
          success: false,
          message: "Please check the submitted information.",
          errors: validation.error.flatten().fieldErrors,
        },
        { status: 400 }
      );
    }

    const wordpressResponse = await fetch(
      `${apiConfig.wordpressUrl}${apiConfig.contactEndpoint}`,
      {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
        },
        body: JSON.stringify(validation.data),
        cache: "no-store",
        signal: AbortSignal.timeout(10000),
      }
    );

    const responseData: unknown = await wordpressResponse.json();

    if (
      !wordpressResponse.ok ||
      typeof responseData !== "object" ||
      responseData === null ||
      !("success" in responseData) ||
      responseData.success !== true
    ) {
      return NextResponse.json(
        {
          success: false,
          message: "We could not submit your message. Please try again.",
        },
        { status: 502 }
      );
    }

    return NextResponse.json(
      {
        success: true,
        message: "Your message has been submitted successfully.",
        submissionId:
          "submissionId" in responseData &&
          typeof responseData.submissionId === "string"
            ? responseData.submissionId
            : undefined,
      },
      { status: 201 }
    );
  } catch {
    return NextResponse.json(
      {
        success: false,
        message: "Unable to reach the contact service. Please try again later.",
      },
      { status: 502 }
    );
  }
}
