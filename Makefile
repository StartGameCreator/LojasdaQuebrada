setup:      ## 1ª vez: monta o Laravel e roda as migrations
	docker compose run --rm php bash /var/www/app/docker/bootstrap.sh
up:         ## sobe tudo (API :8000, front :5173, fila, agendador)
	docker compose up
test:       ## testes Pest
	docker compose run --rm php php artisan test
