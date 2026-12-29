
const wordpressUrl = process.env.NEXA_WORDPRESS_URL;

if (!wordpressUrl) {
  throw new Error("NEXA_WORDPRESS_URL is not configured.");
}

export const apiConfig = {
  wordpressUrl: wordpressUrl.replace(/\/+$/, ""),
  contactEndpoint: "/?rest_route=/nexa/v1/contact",
};
