
import { NextResponse } from "next/server";

import { apiConfig } from "@/lib/api/config";
import { contactSchema } from "@/lib/validations/contact";

const maxBytes = 32 * 1024;

function invalid(status = 400) {
  return NextResponse.json(
    { success: false, message: "Please check the submitted information." },
    { status }
  );
}

export async function POST(request: Request) {
  if (request.headers.get("content-type")?.split(";")[0].trim().toLowerCase() !== "application/json") {
    return invalid(415);
  }
  if (Number(request.headers.get("content-length")) > maxBytes) return invalid(413);
  if (!request.body) return invalid();

  // Count bytes as they arrive, including when Content-Length is absent.
  let body: unknown;
  try {
    const reader = request.body.getReader();
    const decoder = new TextDecoder("utf-8", { fatal: true });
    let text = "";
    let bytes = 0;
    while (true) {
      const { done, value } = await reader.read();
      if (done) break;
      bytes += value.byteLength;
      if (bytes > maxBytes) {
        await reader.cancel();
        return invalid(413);
      }
      text += decoder.decode(value, { stream: true });
    }
    body = JSON.parse(text + decoder.decode());
  } catch {
    return invalid();
  }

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

  try {
    const wordpressResponse = await fetch(
      `${apiConfig.wordpressUrl}${apiConfig.contactEndpoint}`,
      {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
        },
        body: JSON.stringify(validation.data),
        cache: "no-store",
        redirect: "error",
        signal: AbortSignal.timeout(10000),
      }
    );

    if (wordpressResponse.status === 400) return invalid();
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
          typeof responseData.submissionId === "string" &&
          /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i.test(responseData.submissionId)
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
