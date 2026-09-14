FROM node:22-alpine AS frontend
WORKDIR /app
COPY des-web/package*.json ./
RUN npm ci
COPY des-web/ ./
RUN node node_modules/@angular/cli/bin/ng.js build --configuration production --progress=false

FROM nginx:1.27-alpine
COPY deploy/docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=frontend /app/dist/des-web/browser /usr/share/nginx/html
EXPOSE 8080
