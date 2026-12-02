PRAGMA foreign_keys = ON;
BEGIN TRANSACTION;

-- 1. Пять новых пользователей (я и четыре ближайших соседа по списку группы)
INSERT INTO users (first_name, last_name, email, gender, register_date, occupation_id)
VALUES ('Ulyana', 'Ignatieva', 'ulyana.ignatieva@example.com', 'female', date('now'),
        (SELECT id FROM occupations WHERE name = 'student'));
INSERT INTO users (first_name, last_name, email, gender, register_date, occupation_id)
VALUES ('Anastasiya', 'Isak', 'anastasiya.isak@example.com', 'female', date('now'),
        (SELECT id FROM occupations WHERE name = 'student'));
INSERT INTO users (first_name, last_name, email, gender, register_date, occupation_id)
VALUES ('Aleksandr', 'Kachurin', 'aleksandr.kachurin@example.com', 'male', date('now'),
        (SELECT id FROM occupations WHERE name = 'student'));
INSERT INTO users (first_name, last_name, email, gender, register_date, occupation_id)
VALUES ('Artyom', 'Kudryashov', 'artyom.kudryashov@example.com', 'male', date('now'),
        (SELECT id FROM occupations WHERE name = 'student'));
INSERT INTO users (first_name, last_name, email, gender, register_date, occupation_id)
VALUES ('Daniil', 'Levitskiy', 'daniil.levitskiy@example.com', 'male', date('now'),
        (SELECT id FROM occupations WHERE name = 'student'));

-- 2. Три новых фильма разных жанров
INSERT INTO movies (title, year) VALUES ('Dune', 2021);
INSERT INTO movie_genres (movie_id, genre_id)
SELECT m.id, g.id FROM movies m, genres g
WHERE m.title = 'Dune' AND m.year = 2021 AND g.name IN ('Adventure', 'Sci-Fi');

INSERT INTO movies (title, year) VALUES ('Parasite', 2019);
INSERT INTO movie_genres (movie_id, genre_id)
SELECT m.id, g.id FROM movies m, genres g
WHERE m.title = 'Parasite' AND m.year = 2019 AND g.name IN ('Comedy', 'Drama', 'Thriller');

INSERT INTO movies (title, year) VALUES ('Barbie', 2023);
INSERT INTO movie_genres (movie_id, genre_id)
SELECT m.id, g.id FROM movies m, genres g
WHERE m.title = 'Barbie' AND m.year = 2023 AND g.name IN ('Adventure', 'Comedy', 'Fantasy');

-- 3. Три отзыва от меня о добавленных фильмах
INSERT INTO ratings (user_id, movie_id, rating)
SELECT u.id, m.id, 4.5 FROM users u, movies m
WHERE u.email = 'aleksandr.kachurin@example.com' AND m.title = 'Dune' AND m.year = 2021;

INSERT INTO ratings (user_id, movie_id, rating)
SELECT u.id, m.id, 5.0 FROM users u, movies m
WHERE u.email = 'aleksandr.kachurin@example.com' AND m.title = 'Parasite' AND m.year = 2019;

INSERT INTO ratings (user_id, movie_id, rating)
SELECT u.id, m.id, 3.5 FROM users u, movies m
WHERE u.email = 'aleksandr.kachurin@example.com' AND m.title = 'Barbie' AND m.year = 2023;

COMMIT;