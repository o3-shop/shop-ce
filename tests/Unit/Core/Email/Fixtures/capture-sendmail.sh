#!/bin/sh
# Sendmail stand-in for EmailMessageCharacterizationTest: it delivers nothing and stores the
# arguments and the message PHPMailer pipes in, in the files named by O3_MAIL_CAPTURE.
printf '%s\n' "$@" > "${O3_MAIL_CAPTURE:?}.args"
cat > "$O3_MAIL_CAPTURE"
