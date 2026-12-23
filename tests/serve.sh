#!/bin/bash
# Serves a Bludit site as a web host does, with nginx and PHP-FPM: serve.sh <site folder> <php version> <port>
set -eu
site=$(cd "$1" && pwd)
above=$(dirname "$site")
port=$3
run=$(mktemp -d)

cat > "$run/mail.sh" <<END
#!/bin/sh
{ cat; echo; echo =====; } >> $above/mails.txt
END
chmod +x "$run/mail.sh"

cat > "$run/fpm.conf" <<END
[global]
error_log = $run/fpm.log
[www]
listen = 127.0.0.1:9000
pm = static
pm.max_children = 4
clear_env = no
catch_workers_output = yes
php_admin_value[sendmail_path] = $run/mail.sh
php_admin_value[error_log] = $above/php.log
php_admin_flag[log_errors] = on
php_admin_flag[display_errors] = off
END

cat > "$run/nginx.conf" <<END
pid $run/nginx.pid;
error_log $run/nginx.log;
events {}
http {
  include /etc/nginx/mime.types;
  access_log off;
  client_body_temp_path $run/body;
  proxy_temp_path $run/proxy;
  fastcgi_temp_path $run/fastcgi;
  uwsgi_temp_path $run/uwsgi;
  scgi_temp_path $run/scgi;
  server {
    listen 127.0.0.1:$port;
    root $site;
    index index.php;
    location ~ ^/bl-content/(databases|workspaces|pages|tmp)/ { return 404; }
    location / { try_files \$uri \$uri/ /index.php?\$args; }
    location ~ \.php\$ {
      include /etc/nginx/fastcgi_params;
      fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
      fastcgi_pass 127.0.0.1:9000;
    }
  }
}
END

fpm=$(command -v "php-fpm$2" || echo "/usr/sbin/php-fpm$2")
"$fpm" -y "$run/fpm.conf"
nginx -c "$run/nginx.conf"
