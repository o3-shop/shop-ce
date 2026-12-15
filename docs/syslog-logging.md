# Sending the shop log and PHP errors to a syslog server

The shop writes its Monolog log to `source/log/oxideshop.log`. In a container that file lives in the writable
layer: it is lost when the container is recreated and has no size limit. Setting a syslog host sends the log to a
central syslog server instead of, or next to, the file. Without a host nothing changes.

## Configuration

Environment variables (`.env`, or real container environment), read by the core `source/Core/config.inc.php` into `aLogSyslog`:

| Variable | Default | Meaning |
|---|---|---|
| `O3SHOP_CONF_LOG_SYSLOG_HOST` | empty (off) | Syslog server. Setting it turns syslog logging on. |
| `O3SHOP_CONF_LOG_SYSLOG_PORT` | `514` | Server port. |
| `O3SHOP_CONF_LOG_SYSLOG_TRANSPORT` | `udp` | `udp` or `tcp`. |
| `O3SHOP_CONF_LOG_SYSLOG_IDENT` | `o3shop` | Program name in each message. Set it per shop so the server can route by name. |
| `O3SHOP_CONF_LOG_SYSLOG_FACILITY` | `local0` | `user`, `daemon`, `local0` to `local7`, ... |
| `O3SHOP_CONF_LOG_SYSLOG_LEVEL` | empty | Minimum PSR-3 level sent to syslog. Empty uses `O3SHOP_CONF_LOG_LEVEL`. |
| `O3SHOP_CONF_LOG_SYSLOG_PHP_ERRORS` | `1` | Also send PHP warnings/errors to syslog (only while a host is set). |
| `O3SHOP_CONF_LOG_FILE` | `1` | `0` switches `oxideshop.log` off. Only honoured while syslog works. |

Existing shops need no config change: the core config file reads the variables, so only `.env` is touched.
Invalid values (unknown transport, port, level) are reported to PHP's error log and syslog stays off.

## Behaviour

- Messages are RFC 5424: `<PRI>1 TIMESTAMP HOSTNAME IDENT PID - - message`. Multi-line records (stack traces) are
  sent as one syslog message per line. UDP and TCP both use PHP streams; the PHP `sockets` extension is not needed.
- TCP messages end with a newline (non-transparent framing), which rsyslog, syslog-ng and Graylog accept by default.
- `O3SHOP_CONF_LOG_FILE=0` also stops the last-resort fatal error line that bootstrap writes to the log file.
- Stack traces are kept and sent as one message per line (at most 100 lines per record, 8000 bytes per line).
- A syslog problem never breaks a request: the handler is wrapped in Monolog's `WhatFailureGroupHandler`, connect and
  write time out after 2 seconds. After the first failed connect or write to a server, nothing more is sent to it by that
  PHP process, so an unreachable or blackholed host costs the timeout once per process, shared by the shop log and the
  PHP error log, and one line is written to PHP's error log. A long-running CLI process (queue worker, console loop)
  therefore stays without syslog after one failure; there is no retry. The file log is not affected.
- If syslog cannot be set up (e.g. unknown facility) while the file log is switched off, the file log is used anyway.
- PHP errors: Monolog's `ErrorHandler` is registered at bootstrap on a separate syslog-only logger (channel `php`,
  ident and facility as above, level `warning` unless `O3SHOP_CONF_LOG_SYSLOG_LEVEL` is set). The previous error
  handler is still called, so PHP's own `error_log` keeps working. Fatal errors are caught on shutdown. Uncaught
  exceptions are logged by the shop through the main logger and so reach syslog too.

## Examples

Docker compose:

```yaml
services:
  shop:
    environment:
      O3SHOP_CONF_LOG_SYSLOG_HOST: syslog
      O3SHOP_CONF_LOG_SYSLOG_PORT: 514
      O3SHOP_CONF_LOG_SYSLOG_IDENT: shop-example-com
      O3SHOP_CONF_LOG_FILE: 0
  syslog:
    image: balabit/syslog-ng:latest
    volumes:
      - ./syslog-ng.conf:/etc/syslog-ng/syslog-ng.conf:ro
      - ./logs:/var/log/services
```

syslog-ng, one file per program name:

```
source s_net { network(transport("udp") port(514)); network(transport("tcp") port(514)); };
destination d_per_program { file("/var/log/services/${PROGRAM}.log"); };
log { source(s_net); destination(d_per_program); };
```

rsyslog:

```
module(load="imudp") input(type="imudp" port="514")
module(load="imtcp") input(type="imtcp" port="514")
template(name="perProgram" type="string" string="/var/log/services/%programname%.log")
*.* ?perProgram
```

Graylog: add a Syslog UDP or TCP input and point `O3SHOP_CONF_LOG_SYSLOG_HOST` to it.

UDP and TCP send the log as plain text, without TLS. Keep the syslog server on a trusted network: at debug level the log can contain customer data.
