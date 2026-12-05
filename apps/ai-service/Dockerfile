FROM node:20-alpine

WORKDIR /workspace
COPY package.json package-lock.json* ./
COPY apps/web/package.json ./apps/web/package.json
COPY apps/ai-service/package.json ./apps/ai-service/package.json
RUN npm install
COPY apps/ai-service ./apps/ai-service
WORKDIR /workspace/apps/ai-service
EXPOSE 3001
CMD ["npm", "run", "start:dev"]
