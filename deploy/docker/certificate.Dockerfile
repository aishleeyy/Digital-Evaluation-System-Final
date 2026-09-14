FROM alpine:3.22
RUN apk add --no-cache openssl
COPY deploy/generate-offline-certificate.sh /usr/local/bin/generate-offline-certificate
RUN chmod +x /usr/local/bin/generate-offline-certificate
ENV CERT_DIR=/certs
ENTRYPOINT ["generate-offline-certificate"]
