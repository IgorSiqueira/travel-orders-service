-- Cria o banco do serviço de Pedidos de Viagem e o banco usado pelos testes dele.
CREATE DATABASE IF NOT EXISTS travel_orders CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE DATABASE IF NOT EXISTS travel_orders_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE USER IF NOT EXISTS 'travel_orders'@'%' IDENTIFIED BY 'travel_orders';
GRANT ALL PRIVILEGES ON travel_orders.* TO 'travel_orders'@'%';
GRANT ALL PRIVILEGES ON travel_orders_test.* TO 'travel_orders'@'%';
FLUSH PRIVILEGES;
