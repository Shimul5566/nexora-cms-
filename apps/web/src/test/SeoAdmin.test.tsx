import { render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import SeoAdmin from "@/components/SeoAdmin";

describe("SeoAdmin", () => {
  beforeEach(() => {
    vi.stubGlobal("fetch", vi.fn(async (input: string | URL | Request) => {
      const url = typeof input === "string" ? input : input instanceof URL ? input.href : input.url;
      if (url.includes("/overview")) return new Response(JSON.stringify({
        audit: null,
        issues: [],
        seo_metadata_count: 0,
        geo_profile_count: 0,
        llmo_profile_count: 0,
        question_count: 0,
        chunk_count: 0,
        redirect_count: 0,
      }), { status: 200 });
      if (url.includes("/redirects")) return new Response(JSON.stringify({ redirects: [] }), { status: 200 });
      if (url.includes("/geo")) return new Response(JSON.stringify({ profiles: [], entities: [], questions: [], rules: [] }), { status: 200 });
      if (url.includes("/llmo")) return new Response(JSON.stringify({ profiles: [], chunks: [], snapshots: [] }), { status: 200 });
      return new Response("{}", { status: 200 });
    }));
  });

  afterEach(() => vi.unstubAllGlobals());

  it("renders optimization sections and overview metrics", async () => {
    render(<SeoAdmin />);
    expect(await screen.findByRole("heading", { name: "SEO · GEO · LLMO · AIO" })).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Metadata" })).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Redirects" })).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "AIO Assistant" })).toBeInTheDocument();
  });
});
