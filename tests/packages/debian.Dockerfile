# A clean Debian 13 as it comes from the installer: nothing but the system. For tests/packages/probe.py.
FROM debian:trixie
RUN apt-get update && apt-get install -y systemd systemd-sysv && rm -rf /var/lib/apt/lists/* \
    # Debian's image forbids installed services to start; a real computer does not.
    && rm -f /usr/sbin/policy-rc.d
CMD ["/sbin/init"]
