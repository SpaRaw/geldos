import { describe, expect, it, vi } from "vitest";

import {
  apiOriginFrom,
  contentSecurityPolicy,
  htaccess,
  previewHeaders,
} from "./spaHosting.ts";

const api = "https://api.sparaw.de";

function directives(csp: string): Map<string, string[]> {
  return new Map(
    csp.split(";").map((part) => {
      const [name = "", ...values] = part.trim().split(/\s+/u);

      return [name, values];
    }),
  );
}

describe(apiOriginFrom, () => {
  it("is empty without VITE_API_URL, so the SPA calls its own origin", () => {
    expect(apiOriginFrom(undefined)).toBe("");
    expect(apiOriginFrom("")).toBe("");
  });

  it.each([
    ["https://api.sparaw.de", "https://api.sparaw.de"],
    ["https://api.sparaw.de/", "https://api.sparaw.de"],
    ["http://localhost:8100", "http://localhost:8100"],
  ])("keeps the bare origin of %s", (raw, origin) => {
    expect(apiOriginFrom(raw)).toBe(origin);
  });

  it.each([
    "api.sparaw.de",
    "ftp://api.sparaw.de",
    "https://sparaw.de/api",
    "https://api.sparaw.de/?x=1",
    "https://user:secret@api.sparaw.de",
  ])("rejects %s, which is no bare http(s) origin", (raw) => {
    expect(() => apiOriginFrom(raw)).toThrow(/VITE_API_URL/u);
  });
});

describe(contentSecurityPolicy, () => {
  it("lets the SPA call and show images from the API origin only", () => {
    const csp = directives(contentSecurityPolicy(api));

    expect(csp.get("connect-src")).toStrictEqual(["'self'", api]);
    expect(csp.get("img-src")).toStrictEqual(["'self'", "data:", "blob:", api]);
  });

  it.each([
    ["default-src", "'self'"],
    ["script-src", "'self'"],
    ["worker-src", "'self'"],
    ["object-src", "'none'"],
    ["base-uri", "'self'"],
    ["frame-ancestors", "'none'"],
  ])("keeps %s at %s", (directive, value) => {
    expect(directives(contentSecurityPolicy(api)).get(directive)).toStrictEqual(
      [value],
    );
  });

  it("allows no wildcard source", () => {
    expect(contentSecurityPolicy(api)).not.toContain("*");
  });

  it("names no extra origin when the API is on the SPA's origin", () => {
    const csp = directives(contentSecurityPolicy(""));

    expect(csp.get("connect-src")).toStrictEqual(["'self'"]);
    expect(csp.get("img-src")).toStrictEqual(["'self'", "data:", "blob:"]);
  });
});

describe(htaccess, () => {
  const file = htaccess(api);

  it("answers client-side routes with the SPA entry point", () => {
    expect(file).toContain("RewriteEngine On");
    expect(file).toContain("RewriteCond %{REQUEST_FILENAME} !-f");
    expect(file).toContain("RewriteRule ^ index.html [L]");
  });

  const documents = /<FilesMatch "\\\.html\$">([\s\S]*?)<\/FilesMatch>/u.exec(
    file,
  )?.[1];

  it("sends the CSP with the HTML document only", () => {
    expect(documents).toContain(
      `Header always set Content-Security-Policy "${contentSecurityPolicy(api)}"`,
    );
    expect(file.match(/Content-Security-Policy/gu)).toHaveLength(1);
  });

  it("forbids framing and allows the camera for the document", () => {
    expect(documents).toContain('Header always set X-Frame-Options "DENY"');
    expect(documents).toContain(
      'Header always set Permissions-Policy "camera=(self), microphone=(), geolocation=()"',
    );
  });

  it("hardens every response and sends HSTS over https only", () => {
    expect(file).toContain(
      'Header always set X-Content-Type-Options "nosniff"',
    );
    expect(file).toContain('Header always set Referrer-Policy "strict-origin"');
    expect(file).toContain(
      `Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains" "expr=%{HTTPS} == 'on'"`,
    );
  });

  it("revalidates the entry point, service worker and manifest but caches hashed assets for good", () => {
    expect(file).toMatch(
      /<FilesMatch "\^\(index\\\.html\|sw\\\.js\|manifest\\\.webmanifest\)\$">\s+Header always set Cache-Control "no-cache"/u,
    );
    expect(file).toContain(
      'Header always set Cache-Control "public, max-age=31536000, immutable"',
    );
  });

  it("serves the gzip OCR language data as is, without Content-Encoding", () => {
    expect(file).toContain("RemoveEncoding .gz");
  });

  it("lists no directories", () => {
    expect(file).toContain("Options -Indexes -MultiViews");
  });
});

describe(previewHeaders, () => {
  function respond(url: string): Record<string, string> {
    const headers: Record<string, string> = {};
    const response = {
      setHeader: (name: string, value: string) => {
        headers[name] = value;
      },
    };
    const next = vi.fn();

    previewHeaders(api)({ url }, response, next);

    expect(next).toHaveBeenCalledExactlyOnceWith();

    return headers;
  }

  // Apache matches the served file, not the request: the service worker precaches /index.html with a plain
  // fetch and later answers navigations from that copy, so its CSP must not depend on the Accept header.
  it.each(["/", "/accounts", "/f/abc_DEF-123?e=1&c=2", "/index.html"])(
    "sends the production document headers for %s, which serves index.html",
    (url) => {
      const headers = respond(url);

      expect(headers["Content-Security-Policy"]).toBe(
        contentSecurityPolicy(api),
      );
      expect(headers["X-Frame-Options"]).toBe("DENY");
      expect(headers["Referrer-Policy"]).toBe("strict-origin");
    },
  );

  it.each([
    "/assets/index-abc123.js",
    "/ocr/worker.min.js",
    "/sw.js",
    "/manifest.webmanifest",
  ])("keeps %s free of the document CSP, like Apache", (url) => {
    const headers = respond(url);

    expect(headers["Content-Security-Policy"]).toBeUndefined();
    expect(headers["X-Content-Type-Options"]).toBe("nosniff");
  });
});
