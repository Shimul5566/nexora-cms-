import { Module } from "@nestjs/common";
import { HealthController } from "./health.controller";
import { AssistantController } from "./assistant.controller";
import { AssistantService } from "./assistant.service";

@Module({
  controllers: [HealthController, AssistantController],
  providers: [AssistantService],
})
export class AppModule {}
