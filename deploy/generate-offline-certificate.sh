#!/bin/sh
set -eu

event_host="${EVENT_HOST:-${1:-}}"
cert_dir="${CERT_DIR:-$(dirname "$0")/certs}"

if [ -z "$event_host" ] || [ "$event_host" = "CHANGE_TO_RESERVED_LAN_IP" ]; then
    echo "Set EVENT_HOST to the server's reserved LAN IP or DNS name."
    exit 1
fi

mkdir -p "$cert_dir"

ca_key="$cert_dir/rstw-offline-ca.key"
ca_cert="$cert_dir/rstw-offline-ca.crt"
server_key="$cert_dir/rstw-offline-server.key"
server_csr="$cert_dir/rstw-offline-server.csr"
server_cert="$cert_dir/rstw-offline-server.crt"
extensions="$cert_dir/rstw-offline-server.ext"

if [ ! -f "$ca_key" ] || [ ! -f "$ca_cert" ]; then
    openssl genrsa -out "$ca_key" 4096
    openssl req -x509 -new -sha256 -days 3650 \
        -key "$ca_key" \
        -out "$ca_cert" \
        -subj "/CN=RSTW Offline Event CA/O=DOST RSTW"
fi

case "$event_host" in
    *[!0-9.]* ) subject_alt_name="DNS:$event_host" ;;
    * ) subject_alt_name="IP:$event_host" ;;
esac

openssl genrsa -out "$server_key" 2048
openssl req -new -sha256 \
    -key "$server_key" \
    -out "$server_csr" \
    -subj "/CN=$event_host/O=DOST RSTW"

{
    echo "subjectAltName=$subject_alt_name"
    echo "basicConstraints=CA:FALSE"
    echo "keyUsage=digitalSignature,keyEncipherment"
    echo "extendedKeyUsage=serverAuth"
} > "$extensions"

openssl x509 -req -sha256 -days 825 \
    -in "$server_csr" \
    -CA "$ca_cert" \
    -CAkey "$ca_key" \
    -CAcreateserial \
    -out "$server_cert" \
    -extfile "$extensions"

rm -f "$server_csr" "$extensions" "$cert_dir/rstw-offline-ca.srl"
chmod 600 "$ca_key" "$server_key"
chmod 644 "$ca_cert" "$server_cert"

echo "Offline HTTPS certificate generated for $event_host"
