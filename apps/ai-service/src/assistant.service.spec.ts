import { describe, expect, it } from "vitest";
import { AssistantService } from "./assistant.service";

describe("AssistantService", () => {
  const service = new AssistantService();

  it("generates a builder-compatible layout", () => {
    const result = service.generateLayout("Create a landing page with a hero and features", "modern", "desktop");
    expect(result.layout).toHaveProperty("version", 1);
    expect(Array.isArray(result.layout.children)).toBe(true);
    expect(result.layout.children.length).toBeGreaterThan(0);
  });

  it("iterates an existing layout deterministically", () => {
    const layout = { version: 1, children: [{ id: "heading-1", type: "heading", props: { align: "left" } }] };
    const result = service.editLayout(layout, "center all headings");
    const heading = (result.layout.children as Array<{ props: Record<string, unknown> }>)[0];
    expect(heading.props.align).toBe("center");
  });

  it("chunks content for LLMO indexing", () => {
    const result = service.chunk("Word ".repeat(400), "Answer", 180);
    expect(result.chunk_count).toBeGreaterThan(1);
    expect(result.chunks[0].content.length).toBeGreaterThan(0);
  });

  it("analyzes questions and technical SEO content", () => {
    expect(service.analyzeQuestion("Commerce", "Where can I buy this?").intent).toBe("local");
    expect(service.audit({ title: "", description: "", h1_count: 0, word_count: 40 }).score).toBeLessThan(100);
  });
});
