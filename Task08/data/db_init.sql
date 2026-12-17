PRAGMA foreign_keys = ON;

DROP TABLE IF EXISTS master_services;
DROP TABLE IF EXISTS completed_works;
DROP TABLE IF EXISTS appointment_services;
DROP TABLE IF EXISTS appointments;
DROP TABLE IF EXISTS cars;
DROP TABLE IF EXISTS clients;
DROP TABLE IF EXISTS work_shifts;
DROP TABLE IF EXISTS services;
DROP TABLE IF EXISTS employees;

-- Сотрудники. Увольнение фиксируется датой, строки не удаляются:
-- так все данные о работе уволенных остаются в базе.
CREATE TABLE employees (
    id              INTEGER PRIMARY KEY,
    last_name       VARCHAR(40)  NOT NULL,
    first_name      VARCHAR(40)  NOT NULL,
    middle_name     VARCHAR(40),
    phone           VARCHAR(20)  NOT NULL UNIQUE,
    position        VARCHAR(20)  NOT NULL DEFAULT 'мастер'
                    CHECK (position IN ('мастер', 'администратор')),
    hire_date       VARCHAR(10)  NOT NULL DEFAULT (date('now')),
    dismissal_date  VARCHAR(10),
    revenue_percent REAL         NOT NULL DEFAULT 0
                    CHECK (revenue_percent >= 0 AND revenue_percent <= 100),
    CHECK (dismissal_date IS NULL OR dismissal_date >= hire_date)
);

-- Индивидуальный график работы мастеров (по конкретным датам).
CREATE TABLE work_shifts (
    id          INTEGER PRIMARY KEY,
    employee_id INTEGER     NOT NULL REFERENCES employees(id) ON DELETE RESTRICT,
    work_date   VARCHAR(10) NOT NULL,
    start_time  VARCHAR(5)  NOT NULL DEFAULT '09:00',
    end_time    VARCHAR(5)  NOT NULL DEFAULT '18:00',
    UNIQUE (employee_id, work_date),
    CHECK (end_time > start_time)
);

-- Справочник услуг.
CREATE TABLE services (
    id           INTEGER PRIMARY KEY,
    name         VARCHAR(100) NOT NULL UNIQUE,
    duration_min INTEGER      NOT NULL CHECK (duration_min > 0),
    price        REAL         NOT NULL CHECK (price >= 0)
);

CREATE TABLE clients (
    id         INTEGER PRIMARY KEY,
    last_name  VARCHAR(40) NOT NULL,
    first_name VARCHAR(40) NOT NULL,
    phone      VARCHAR(20) NOT NULL UNIQUE
);

CREATE TABLE cars (
    id        INTEGER PRIMARY KEY,
    client_id INTEGER     NOT NULL REFERENCES clients(id) ON DELETE RESTRICT,
    plate     VARCHAR(15) NOT NULL UNIQUE,
    model     VARCHAR(50) NOT NULL
);

-- Предварительная запись к мастеру. Время окончания не хранится:
-- оно вычисляется как начало плюс сумма длительностей выбранных услуг.
CREATE TABLE appointments (
    id          INTEGER PRIMARY KEY,
    employee_id INTEGER     NOT NULL REFERENCES employees(id) ON DELETE RESTRICT,
    car_id      INTEGER     NOT NULL REFERENCES cars(id) ON DELETE RESTRICT,
    start_at    VARCHAR(16) NOT NULL,
    status      VARCHAR(20) NOT NULL DEFAULT 'запланирована'
                CHECK (status IN ('запланирована', 'выполнена', 'отменена', 'клиент не пришёл')),
    created_at  VARCHAR(19) NOT NULL DEFAULT (datetime('now')),
    UNIQUE (employee_id, start_at)
);

-- Услуги, выбранные в записи (связь «многие ко многим»).
-- Цена копируется на момент записи, потому что прайс со временем меняется.
CREATE TABLE appointment_services (
    appointment_id INTEGER NOT NULL REFERENCES appointments(id) ON DELETE CASCADE,
    service_id     INTEGER NOT NULL REFERENCES services(id) ON DELETE RESTRICT,
    price          REAL    NOT NULL CHECK (price >= 0),
    PRIMARY KEY (appointment_id, service_id)
);

-- Фактически выполненные работы. Работа может быть без записи (appointment_id NULL).
CREATE TABLE completed_works (
    id             INTEGER PRIMARY KEY,
    employee_id    INTEGER     NOT NULL REFERENCES employees(id) ON DELETE RESTRICT,
    service_id     INTEGER     NOT NULL REFERENCES services(id) ON DELETE RESTRICT,
    appointment_id INTEGER     REFERENCES appointments(id) ON DELETE SET NULL,
    work_date      VARCHAR(10) NOT NULL DEFAULT (date('now')),
    price          REAL        NOT NULL CHECK (price >= 0),
    duration_min   INTEGER     NOT NULL CHECK (duration_min > 0)
);

-- Какие услуги может выполнять мастер (связь «многие ко многим»).
-- Это свойство самого сотрудника, поэтому записи удаляются каскадом.
CREATE TABLE master_services (
    employee_id INTEGER NOT NULL REFERENCES employees(id) ON DELETE CASCADE,
    service_id  INTEGER NOT NULL REFERENCES services(id)  ON DELETE CASCADE,
    PRIMARY KEY (employee_id, service_id)
);

CREATE INDEX idx_employees_last_name   ON employees(last_name);
CREATE INDEX idx_cars_client           ON cars(client_id);
CREATE INDEX idx_appointments_car      ON appointments(car_id);
CREATE INDEX idx_works_employee_date   ON completed_works(employee_id, work_date);
CREATE INDEX idx_works_service         ON completed_works(service_id);

BEGIN TRANSACTION;

-- Сотрудники
INSERT INTO employees (id, last_name, first_name, middle_name, phone, position, hire_date, dismissal_date, revenue_percent) VALUES
    (1, 'Иванов', 'Сергей', 'Петрович', '+79001112201', 'мастер', '2022-03-01', NULL, 40),
    (2, 'Петров', 'Алексей', 'Николаевич', '+79001112202', 'мастер', '2021-06-15', NULL, 35),
    (3, 'Смирнов', 'Дмитрий', 'Андреевич', '+79001112203', 'мастер', '2023-01-10', '2026-10-31', 30),
    (4, 'Кузнецова', 'Елена', 'Викторовна', '+79001112204', 'администратор', '2020-09-01', NULL, 0),
    (5, 'Соколов', 'Игорь', 'Олегович', '+79001112205', 'мастер', '2024-05-20', NULL, 45);

-- Справочник услуг
INSERT INTO services (id, name, duration_min, price) VALUES
    (1, 'Замена масла и фильтра', 40, 1500),
    (2, 'Диагностика ходовой части', 30, 1000),
    (3, 'Замена тормозных колодок', 60, 2500),
    (4, 'Шиномонтаж (комплект)', 60, 2000),
    (5, 'Балансировка колёс', 30, 800),
    (6, 'Компьютерная диагностика двигателя', 45, 1800),
    (7, 'Замена аккумулятора', 20, 700),
    (8, 'Развал-схождение', 60, 2200);

-- Клиенты и автомобили
INSERT INTO clients (id, last_name, first_name, phone) VALUES
    (1, 'Орлов', 'Максим', '+79025000001'),
    (2, 'Лебедев', 'Артём', '+79025000002'),
    (3, 'Волкова', 'Ирина', '+79025000003'),
    (4, 'Новиков', 'Павел', '+79025000004'),
    (5, 'Морозова', 'Анна', '+79025000005');
INSERT INTO cars (id, client_id, plate, model) VALUES
    (1, 1, 'А123ВС13', 'Lada Vesta'),
    (2, 2, 'В456ЕК13', 'Hyundai Solaris'),
    (3, 3, 'Е789МН13', 'Kia Rio'),
    (4, 4, 'К321ОР13', 'Toyota Camry'),
    (5, 5, 'М654СТ13', 'Skoda Octavia'),
    (6, 1, 'Н987УХ13', 'Renault Duster'),
    (7, 3, 'О246АА13', 'Volkswagen Polo');

-- Графики работы мастеров
INSERT INTO work_shifts (employee_id, work_date, start_time, end_time) VALUES
    (1, '2026-11-02', '09:00', '18:00'),
    (1, '2026-11-03', '09:00', '18:00'),
    (1, '2026-11-04', '09:00', '18:00'),
    (1, '2026-11-05', '09:00', '18:00'),
    (1, '2026-11-06', '09:00', '18:00'),
    (1, '2026-11-09', '09:00', '18:00'),
    (1, '2026-11-10', '09:00', '18:00'),
    (1, '2026-11-11', '09:00', '18:00'),
    (1, '2026-11-12', '09:00', '18:00'),
    (1, '2026-11-13', '09:00', '18:00'),
    (1, '2026-11-16', '09:00', '18:00'),
    (1, '2026-11-17', '09:00', '18:00'),
    (1, '2026-11-18', '09:00', '18:00'),
    (1, '2026-11-19', '09:00', '18:00'),
    (1, '2026-11-20', '09:00', '18:00'),
    (1, '2026-11-23', '09:00', '18:00'),
    (1, '2026-11-24', '09:00', '18:00'),
    (1, '2026-11-25', '09:00', '18:00'),
    (1, '2026-11-26', '09:00', '18:00'),
    (1, '2026-11-27', '09:00', '18:00'),
    (1, '2026-11-30', '09:00', '18:00'),
    (1, '2026-12-01', '09:00', '18:00'),
    (1, '2026-12-02', '09:00', '18:00'),
    (1, '2026-12-03', '09:00', '18:00'),
    (1, '2026-12-04', '09:00', '18:00'),
    (1, '2026-12-07', '09:00', '18:00'),
    (1, '2026-12-08', '09:00', '18:00'),
    (1, '2026-12-09', '09:00', '18:00'),
    (1, '2026-12-10', '09:00', '18:00'),
    (1, '2026-12-11', '09:00', '18:00'),
    (2, '2026-11-03', '10:00', '19:00'),
    (2, '2026-11-04', '10:00', '19:00'),
    (2, '2026-11-05', '10:00', '19:00'),
    (2, '2026-11-06', '10:00', '19:00'),
    (2, '2026-11-07', '10:00', '19:00'),
    (2, '2026-11-10', '10:00', '19:00'),
    (2, '2026-11-11', '10:00', '19:00'),
    (2, '2026-11-12', '10:00', '19:00'),
    (2, '2026-11-13', '10:00', '19:00'),
    (2, '2026-11-14', '10:00', '19:00'),
    (2, '2026-11-17', '10:00', '19:00'),
    (2, '2026-11-18', '10:00', '19:00'),
    (2, '2026-11-19', '10:00', '19:00'),
    (2, '2026-11-20', '10:00', '19:00'),
    (2, '2026-11-21', '10:00', '19:00'),
    (2, '2026-11-24', '10:00', '19:00'),
    (2, '2026-11-25', '10:00', '19:00'),
    (2, '2026-11-26', '10:00', '19:00'),
    (2, '2026-11-27', '10:00', '19:00'),
    (2, '2026-11-28', '10:00', '19:00'),
    (2, '2026-12-01', '10:00', '19:00'),
    (2, '2026-12-02', '10:00', '19:00'),
    (2, '2026-12-03', '10:00', '19:00'),
    (2, '2026-12-04', '10:00', '19:00'),
    (2, '2026-12-05', '10:00', '19:00'),
    (2, '2026-12-08', '10:00', '19:00'),
    (2, '2026-12-09', '10:00', '19:00'),
    (2, '2026-12-10', '10:00', '19:00'),
    (2, '2026-12-11', '10:00', '19:00'),
    (2, '2026-12-12', '10:00', '19:00'),
    (5, '2026-11-02', '09:00', '17:00'),
    (5, '2026-11-04', '09:00', '17:00'),
    (5, '2026-11-06', '09:00', '17:00'),
    (5, '2026-11-07', '09:00', '17:00'),
    (5, '2026-11-09', '09:00', '17:00'),
    (5, '2026-11-11', '09:00', '17:00'),
    (5, '2026-11-13', '09:00', '17:00'),
    (5, '2026-11-14', '09:00', '17:00'),
    (5, '2026-11-16', '09:00', '17:00'),
    (5, '2026-11-18', '09:00', '17:00'),
    (5, '2026-11-20', '09:00', '17:00'),
    (5, '2026-11-21', '09:00', '17:00'),
    (5, '2026-11-23', '09:00', '17:00'),
    (5, '2026-11-25', '09:00', '17:00'),
    (5, '2026-11-27', '09:00', '17:00'),
    (5, '2026-11-28', '09:00', '17:00'),
    (5, '2026-11-30', '09:00', '17:00'),
    (5, '2026-12-02', '09:00', '17:00'),
    (5, '2026-12-04', '09:00', '17:00'),
    (5, '2026-12-05', '09:00', '17:00'),
    (5, '2026-12-07', '09:00', '17:00'),
    (5, '2026-12-09', '09:00', '17:00'),
    (5, '2026-12-11', '09:00', '17:00'),
    (5, '2026-12-12', '09:00', '17:00'),
    (3, '2026-10-05', '09:00', '18:00'),
    (3, '2026-10-06', '09:00', '18:00'),
    (3, '2026-10-07', '09:00', '18:00'),
    (3, '2026-10-08', '09:00', '18:00'),
    (3, '2026-10-09', '09:00', '18:00'),
    (3, '2026-10-12', '09:00', '18:00'),
    (3, '2026-10-13', '09:00', '18:00'),
    (3, '2026-10-14', '09:00', '18:00'),
    (3, '2026-10-15', '09:00', '18:00'),
    (3, '2026-10-16', '09:00', '18:00'),
    (3, '2026-10-19', '09:00', '18:00'),
    (3, '2026-10-20', '09:00', '18:00'),
    (3, '2026-10-21', '09:00', '18:00'),
    (3, '2026-10-22', '09:00', '18:00'),
    (3, '2026-10-23', '09:00', '18:00'),
    (3, '2026-10-26', '09:00', '18:00'),
    (3, '2026-10-27', '09:00', '18:00'),
    (3, '2026-10-28', '09:00', '18:00'),
    (3, '2026-10-29', '09:00', '18:00'),
    (3, '2026-10-30', '09:00', '18:00');

-- Предварительные записи
INSERT INTO appointments (id, employee_id, car_id, start_at, status) VALUES
    (1, 3, 1, '2026-10-12 10:00', 'выполнена'),
    (2, 3, 2, '2026-10-14 11:00', 'выполнена'),
    (3, 3, 3, '2026-10-20 09:30', 'выполнена'),
    (4, 3, 4, '2026-10-27 14:00', 'выполнена'),
    (5, 1, 1, '2026-11-03 09:00', 'выполнена'),
    (6, 1, 5, '2026-11-05 10:00', 'выполнена'),
    (7, 2, 2, '2026-11-04 10:30', 'выполнена'),
    (8, 2, 6, '2026-11-10 12:00', 'выполнена'),
    (9, 5, 3, '2026-11-09 09:00', 'выполнена'),
    (10, 5, 7, '2026-11-13 11:00', 'отменена'),
    (11, 1, 4, '2026-11-17 15:00', 'клиент не пришёл'),
    (12, 2, 1, '2026-11-21 13:00', 'выполнена'),
    (13, 5, 5, '2026-11-25 09:30', 'выполнена'),
    (14, 1, 6, '2026-12-03 09:00', 'запланирована'),
    (15, 2, 7, '2026-12-04 11:00', 'запланирована'),
    (16, 5, 2, '2026-12-05 10:00', 'запланирована');

-- Услуги в записях (цена на момент записи)
INSERT INTO appointment_services (appointment_id, service_id, price) VALUES
    (1, 1, 1500),
    (2, 3, 2500),
    (2, 5, 800),
    (3, 6, 1800),
    (4, 4, 2000),
    (4, 5, 800),
    (5, 1, 1500),
    (5, 2, 1000),
    (6, 3, 2500),
    (7, 6, 1800),
    (7, 7, 700),
    (8, 8, 2200),
    (9, 4, 2000),
    (9, 5, 800),
    (10, 1, 1500),
    (11, 2, 1000),
    (12, 3, 2500),
    (12, 5, 800),
    (13, 6, 1800),
    (14, 1, 1500),
    (14, 5, 800),
    (15, 8, 2200),
    (16, 3, 2500);

-- Фактически выполненные работы
INSERT INTO completed_works (employee_id, service_id, appointment_id, work_date, price, duration_min) VALUES
    (3, 1, 1, '2026-10-12', 1500, 40),
    (3, 3, 2, '2026-10-14', 2500, 60),
    (3, 5, 2, '2026-10-14', 800, 30),
    (3, 6, 3, '2026-10-20', 1800, 45),
    (3, 4, 4, '2026-10-27', 2000, 60),
    (3, 5, 4, '2026-10-27', 800, 30),
    (1, 1, 5, '2026-11-03', 1500, 40),
    (1, 2, 5, '2026-11-03', 1000, 30),
    (1, 3, 6, '2026-11-05', 2300, 60),
    (2, 6, 7, '2026-11-04', 1800, 45),
    (2, 7, 7, '2026-11-04', 700, 20),
    (2, 8, 8, '2026-11-10', 2200, 60),
    (5, 4, 9, '2026-11-09', 2000, 60),
    (5, 5, 9, '2026-11-09', 800, 30),
    (2, 3, 12, '2026-11-21', 2500, 60),
    (2, 5, 12, '2026-11-21', 800, 30),
    (5, 6, 13, '2026-11-25', 1800, 45),
    (1, 5, NULL, '2026-11-12', 800, 30),
    (2, 7, NULL, '2026-11-18', 700, 20),
    (5, 1, NULL, '2026-11-20', 1500, 40),
    (3, 7, NULL, '2026-10-22', 700, 20);

-- Услуги, которые умеют выполнять мастера
INSERT INTO master_services (employee_id, service_id) VALUES
    (1, 1), (1, 2), (1, 3), (1, 5), (1, 6),
    (2, 3), (2, 5), (2, 6), (2, 7), (2, 8),
    (3, 1), (3, 3), (3, 4), (3, 5), (3, 6), (3, 7),
    (5, 1), (5, 3), (5, 4), (5, 5), (5, 6);

-- Графики работающих мастеров на 120 дней вперёд от даты создания базы
-- (чтобы форма записи сразу имела свободное время). Дни недели: 0 - воскресенье, 1 - понедельник.
WITH RECURSIVE days(d) AS (
    SELECT date('now')
    UNION ALL
    SELECT date(d, '+1 day') FROM days WHERE d < date('now', '+120 days')
),
patterns(employee_id, weekday, start_time, end_time) AS (
    VALUES (1, '1', '09:00', '18:00'), (1, '2', '09:00', '18:00'), (1, '3', '09:00', '18:00'),
           (1, '4', '09:00', '18:00'), (1, '5', '09:00', '18:00'),
           (2, '2', '10:00', '19:00'), (2, '3', '10:00', '19:00'), (2, '4', '10:00', '19:00'),
           (2, '5', '10:00', '19:00'), (2, '6', '10:00', '19:00'),
           (5, '1', '09:00', '17:00'), (5, '3', '09:00', '17:00'), (5, '5', '09:00', '17:00'),
           (5, '6', '09:00', '17:00')
)
INSERT OR IGNORE INTO work_shifts (employee_id, work_date, start_time, end_time)
SELECT p.employee_id, days.d, p.start_time, p.end_time
FROM days JOIN patterns p ON p.weekday = strftime('%w', days.d);

COMMIT;
