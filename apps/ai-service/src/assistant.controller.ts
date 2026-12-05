import { Body, Controller, Post } from "@nestjs/common";
import { AssistantService } from "./assistant.service";

type AssistantRequest = {
  tenant_id: string;
  purpose: string;
  question: string;
  entity_type?: string;
  entity_id?: string;
};

@Controller("ai")
export class AssistantController {
  constructor(private readonly assistant: AssistantService) {}

  @Post("assist")
  assist(@Body() body: AssistantRequest) {
    return this.assistant.assist(body);
  }

  @Post("analyze-question")
  analyzeQuestion(@Body() body: { topic?: string; question: string }) {
    return this.assistant.analyzeQuestion(body.topic ?? "General", body.question);
  }

  @Post("chunk")
  chunk(@Body() body: { heading?: string; content: string; max_words?: number }) {
    return this.assistant.chunk(body.content, body.heading, body.max_words);
  }

  @Post("audit")
  audit(@Body() body: Record<string, unknown>) {
    return this.assistant.audit(body);
  }

  @Post("generate-layout")
  generateLayout(@Body() body: { prompt: string; style?: string; device?: string }) {
    return this.assistant.generateLayout(body.prompt, body.style, body.device);
  }

  @Post("edit-layout")
  editLayout(@Body() body: { prompt: string; layout: Record<string, unknown> }) {
    return this.assistant.editLayout(body.layout, body.prompt);
  }
}
