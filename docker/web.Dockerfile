# Build kedua aplikasi React, lalu sajikan dengan Nginx. Build context: root repo.
FROM node:24-alpine AS build
WORKDIR /app
COPY package.json package-lock.json ./
COPY apps/customer/package.json apps/customer/
COPY apps/admin/package.json apps/admin/
COPY packages/shared/package.json packages/shared/
# Hanya dependensi workspace; firebase-tools dkk. di root tidak dibutuhkan untuk build.
RUN npm ci --no-audit --no-fund -w apps/customer -w apps/admin -w packages/shared
COPY apps apps
COPY packages packages
# Relatif: Nginx meneruskan /api/v1 ke Laravel di origin yang sama, jadi domain tidak tertanam di build.
ENV VITE_API_URL=/api/v1
RUN npm run build

FROM nginx:stable-alpine
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx/app.inc /etc/nginx/app.inc
COPY --from=build /app/apps/customer/dist /srv/customer
COPY --from=build /app/apps/admin/dist /srv/admin
