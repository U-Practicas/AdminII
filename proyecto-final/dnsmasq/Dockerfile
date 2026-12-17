FROM alpine:3.20
RUN apk add --no-cache dnsmasq
COPY dnsmasq.conf /etc/dnsmasq.conf
EXPOSE 53/udp 53/tcp 67/udp
CMD ["dnsmasq", "--no-daemon", "--conf-file=/etc/dnsmasq.conf", "--log-facility=-"]
