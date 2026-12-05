import { Injectable } from "@nestjs/common";

type AssistantRequest = {
  tenant_id: string;
  purpose: string;
  question: string;
  entity_type?: string;
  entity_id?: string;
};

@Injectable()
export class AssistantService {
  private id(prefix: string) {
    return `${prefix}-${Math.random().toString(36).slice(2, 10)}`;
  }

  private countNodes(nodes: Array<Record<string, unknown>>): number {
    return nodes.reduce((count, node) => {
      const children = Array.isArray(node.children) ? node.children as Array<Record<string, unknown>> : [];
      return count + 1 + this.countNodes(children);
    }, 0);
  }

  generateLayout(prompt: string, style = "modern", device = "desktop") {
    const normalized = prompt.toLowerCase();
    const include = (label: string) => normalized.includes(label);
    const children: Array<Record<string, unknown>> = [];
    const sectionId = this.id("section");

    children.push({
      id: this.id("section"),
      type: "section",
      props: {
        background: include("dark") ? "#0f172a" : "#ffffff",
        padding: device === "mobile" ? 20 : 48,
        columns: 1,
      },
      children: [
        {
          id: this.id("heading"),
          type: "heading",
          props: {
            text: include("landing") ? "Build Your Next Digital Experience" : "A clear answer for your audience",
            level: "h1",
            align: "center",
          },
        },
        {
          id: this.id("text"),
          type: "text",
          props: {
            text: include("commerce")
              ? "Explore products, compare options, and complete a secure checkout."
              : include("blog")
                ? "Read useful stories, practical guidance, and clear perspectives."
                : "Present a focused message that explains the value and next step.",
            align: "center",
            binding: "tenant.name",
          },
        },
        {
          id: this.id("button"),
          type: "button",
          props: {
            text: include("commerce") ? "Shop now" : "Get started",
            url: include("commerce") ? "/store" : "#",
            variant: style === "bold" ? "primary" : "secondary",
            align: "center",
          },
        },
      ],
    });

    if (include("feature") || include("service") || include("landing")) {
      children.push({
        id: sectionId,
        type: "section",
        props: { background: include("dark") ? "#111827" : "#f8fafc", padding: device === "mobile" ? 20 : 36, columns: 3 },
        children: [
          { id: this.id("heading"), type: "heading", props: { text: "Feature one", level: "h3", align: "left" } },
          { id: this.id("heading"), type: "heading", props: { text: "Feature two", level: "h3", align: "left" } },
          { id: this.id("heading"), type: "heading", props: { text: "Feature three", level: "h3", align: "left" } },
        ],
      });
    }

    if (include("image") || include("portfolio") || include("gallery")) {
      children.push({
        id: this.id("section"),
        type: "section",
        props: { background: "#ffffff", padding: 32, columns: 1 },
        children: [{
          id: this.id("image"),
          type: "image",
          props: { src: "", alt: "Generated placeholder image", width: 800, height: 450 },
        }],
      });
    }

    return {
      layout: { version: 1, children },
      explanation: {
        summary: "Generated a restrained responsive layout from the natural-language brief.",
        style,
        device,
        widget_count: this.countNodes(children),
        safety: "No external scripts or untrusted renderer code were generated.",
      },
    };
  }

  editLayout(layout: Record<string, unknown>, prompt: string) {
    const normalized = structuredClone(layout);
    const children = Array.isArray(normalized.children) ? normalized.children as Array<Record<string, unknown>> : [];
    const requested = prompt.toLowerCase();
    if (requested.includes("dark")) {
      for (const node of children) {
        if (node.type === "section") {
          node.props = { ...(typeof node.props === "object" && node.props ? node.props as Record<string, unknown> : {}), background: "#0f172a" };
        }
      }
    }
    if (requested.includes("more spacing") || requested.includes("larger padding")) {
      for (const node of children) {
        if (node.type === "section") {
          node.props = { ...(typeof node.props === "object" && node.props ? node.props as Record<string, unknown> : {}), padding: 64 };
        }
      }
    }
    if (requested.includes("center")) {
      const walk = (nodes: Array<Record<string, unknown>>) => {
        for (const node of nodes) {
          if (node.type === "heading" || node.type === "text" || node.type === "button") {
            node.props = { ...(typeof node.props === "object" && node.props ? node.props as Record<string, unknown> : {}), align: "center" };
          }
          if (Array.isArray(node.children)) walk(node.children as Array<Record<string, unknown>>);
        }
      };
      walk(children);
    }
    normalized.children = children;
    return {
      layout: normalized,
      explanation: {
        summary: "Applied the requested deterministic layout edits.",
        prompt,
        widget_count: this.countNodes(children),
      },
    };
  }

  assist(request: AssistantRequest) {
    const question = request.question.trim();
    const topic = request.entity_type ?? "Nexora content";
    const stripped = this.stripHtml(question);
    const answer = this.buildAnswer(topic, stripped);
    return {
      answer,
      citations: request.entity_id
        ? [{ type: request.entity_type ?? "entity", id: request.entity_id, scope: "tenant" }]
        : [],
      metadata: {
        purpose: request.purpose,
        provider: "nexora-extractive",
        model: "question-answering-v1",
        tenant_scoped: true,
      },
      safety_flags: [],
    };
  }

  analyzeQuestion(topic: string, question: string) {
    const normalized = question.trim();
    const intent = /\b(where|location|near|address|open)\b/i.test(normalized)
      ? "local"
      : /\b(buy|price|cost|order|checkout|coupon)\b/i.test(normalized)
        ? "commercial"
        : /\b(how|what|why|can|which|when)\b/i.test(normalized)
          ? "informational"
          : "navigational";
    const heading = normalized
      .replace(/[?!.]+$/g, "")
      .replace(/^(what|how|why|where|when)\b/i, (value) => value[0].toUpperCase() + value.slice(1));
    return {
      topic,
      question: normalized,
      intent,
      recommended_heading: heading,
      answer_status: "missing",
      authority_score: 50,
    };
  }

  chunk(content: string, heading?: string, maxWords = 180) {
    const words = this.stripHtml(content).replace(/\s+/g, " ").trim().split(/\s+/).filter(Boolean);
    const size = Math.min(500, Math.max(30, maxWords));
    const chunks: Array<{ chunk_index: number; heading: string | null; summary: string; content: string }> = [];
    for (let offset = 0; offset < words.length; offset += size) {
      const text = words.slice(offset, offset + size).join(" ");
      chunks.push({
        chunk_index: chunks.length,
        heading: heading ?? null,
        summary: text.slice(0, 500),
        content: text,
      });
    }
    return { chunk_count: chunks.length, chunks };
  }

  audit(input: Record<string, unknown>) {
    const issues: Array<{ severity: string; code: string; title: string; recommendation: string }> = [];
    const title = typeof input.title === "string" ? input.title : "";
    const description = typeof input.description === "string" ? input.description : "";
    const canonical = typeof input.canonical_url === "string" ? input.canonical_url : "";
    const h1Count = typeof input.h1_count === "number" ? input.h1_count : 0;
    const missingAlts = typeof input.image_missing_alt_count === "number" ? input.image_missing_alt_count : 0;
    const wordCount = typeof input.word_count === "number" ? input.word_count : 0;

    if (!title) issues.push({ severity: "high", code: "missing_title", title: "Missing title", recommendation: "Add a unique descriptive title." });
    if (title && (title.length < 30 || title.length > 60)) issues.push({ severity: "medium", code: "title_length", title: "Title length review", recommendation: "Use a 30–60 character title." });
    if (!description) issues.push({ severity: "high", code: "missing_description", title: "Missing description", recommendation: "Add a concise meta description." });
    if (!canonical) issues.push({ severity: "medium", code: "missing_canonical", title: "Missing canonical", recommendation: "Add a self-referencing canonical URL." });
    if (h1Count !== 1) issues.push({ severity: "medium", code: "h1_count", title: "H1 structure review", recommendation: "Use exactly one primary H1." });
    if (missingAlts > 0) issues.push({ severity: "medium", code: "missing_image_alt", title: "Missing image alt text", recommendation: "Describe informative images." });
    if (wordCount < 300) issues.push({ severity: "low", code: "thin_content", title: "Content depth review", recommendation: "Add complete answer-oriented information." });

    const deduction = issues.reduce((total, issue) => total + ({ critical: 25, high: 15, medium: 8, low: 4, info: 1 }[issue.severity] ?? 1), 0);
    return {
      score: Math.max(0, 100 - deduction),
      status: deduction >= 30 ? "failed" : deduction >= 10 ? "warnings" : "passed",
      issues,
    };
  }

  private stripHtml(value: string) {
    return value.replace(/<[^>]*>/g, " ").replace(/&nbsp;/g, " ").replace(/\s+/g, " ").trim();
  }

  private buildAnswer(topic: string, question: string) {
    const normalized = question.toLowerCase();
    if (normalized.includes("publish") || normalized.includes("seo")) {
      return `The ${topic} record should be tenant-scoped, use the canonical URL, and include title, description, H1, structured data, and answer-oriented content before publication.`;
    }
    if (normalized.includes("chunk") || normalized.includes("llm")) {
      return `Create short semantic chunks with one clear heading and claim per chunk, preserve citations and entity relationships, and exclude private or draft content from the ${topic} index.`;
    }
    if (normalized.includes("geo") || normalized.includes("region")) {
      return `GEO output should prioritize the canonical entity, verified factual claims, regional applicability, and transparent source URLs for ${topic}.`;
    }
    return `Use the published ${topic} entity as the source of truth. Answer directly, preserve uncertainty, and cite tenant-owned canonical evidence rather than inventing facts.`;
  }
}
