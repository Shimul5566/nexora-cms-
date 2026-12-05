import { render, screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it, vi } from "vitest";
import VisualBuilder from "@/components/VisualBuilder";

describe("VisualBuilder preview", () => {
  afterEach(() => vi.unstubAllGlobals());

  it("uses the demo canvas when the builder API responds with an error", async () => {
    vi.stubGlobal("fetch", vi.fn(async () => new Response(
      JSON.stringify({ message: "Authentication required." }),
      { status: 401 },
    )));

    render(<VisualBuilder />);

    expect(await screen.findByText("Bestsellers")).toBeInTheDocument();
    expect(screen.getByRole("status")).toHaveTextContent("Builder request failed (401)");

    await userEvent.click(screen.getByRole("button", { name: "Heading" }));
    expect(await screen.findByText("A beautiful heading")).toBeInTheDocument();
  });
});
