INSERT INTO users (username, email, password_hash, role)
VALUES ('admin', 'admin@example.test', '$2y$12$Emw8dUVZjgFqf29FLIwseuTEvgQ6zGHu9RcOXn8eJCFPeNi7UK5Ay', 'admin');

INSERT INTO categories (name, description) VALUES
('PHP', 'PHP language questions and discussion'),
('Databases', 'SQL and database design'),
('Learning', 'Programming learning strategies and resources');
