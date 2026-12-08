from contextlib import contextmanager
import json
import os
from pathlib import Path
import shutil
import sqlite3
import subprocess


class Row(tuple):
    def __new__(cls, columns, values):
        row = super().__new__(cls, values)
        row.columns = columns
        return row

    def keys(self):
        return self.columns

    def __getitem__(self, index):
        if isinstance(index, str):
            index = self.columns.index(index)
        return super().__getitem__(index)


class Result:
    def __init__(self, columns, rows, rowcount, lastrowid):
        self.rows = iter(Row(columns, values) for values in rows)
        self.rowcount = rowcount
        self.lastrowid = lastrowid

    def __iter__(self):
        return self.rows

    def fetchone(self):
        return next(self.rows, None)

    def fetchall(self):
        return list(self.rows)


class Connection:
    def __init__(self):
        xampp_php = Path('C:/xampp/php/php.exe')
        php = os.environ.get('FERREMAX_PHP') or shutil.which('php')
        if not php and xampp_php.is_file():
            php = str(xampp_php)
        if not php:
            raise RuntimeError('Configura FERREMAX_PHP con la ruta de PHP con PDO MySQL.')
        self.process = subprocess.Popen(
            [php, str(Path(__file__).with_name('mysql_bridge.php'))],
            stdin=subprocess.PIPE, stdout=subprocess.PIPE, encoding='utf-8',
            creationflags=getattr(subprocess, 'CREATE_NO_WINDOW', 0),
        )
        try:
            self._receive()
        except Exception:
            self.close()
            raise

    def _receive(self):
        line = self.process.stdout.readline()
        if not line:
            raise RuntimeError('PHP termino sin responder. Comprueba PDO MySQL.')
        payload = json.loads(line)
        if isinstance(payload, dict) and 'error' in payload:
            if str(payload.get('state', '')).startswith('23'):
                raise sqlite3.IntegrityError(payload['error'])
            raise RuntimeError(payload['error'])
        return payload

    def execute(self, sql, parameters=()):
        sql = (sql.replace('INSERT OR IGNORE', 'INSERT IGNORE')
               .replace('INSERT OR REPLACE', 'REPLACE')
               .replace(' COLLATE NOCASE', '')
               .replace('MIN(Stock_Reservable,Stock_Total-?)', 'LEAST(Stock_Reservable,Stock_Total)')
               .replace('MAX(i.Stock_Minimo,5)', 'GREATEST(i.Stock_Minimo,5)')
               .replace("date(Fecha_Venta,'-5 hours')", 'DATE(Fecha_Venta - INTERVAL 5 HOUR)')
               .replace("date('now','-5 hours')", 'DATE(CURRENT_TIMESTAMP - INTERVAL 5 HOUR)'))
        if 'LEAST(Stock_Reservable,Stock_Total)' in sql:
            # MariaDB evalua SET de izquierda a derecha: Stock_Total ya fue reducido.
            parameters = (parameters[0], parameters[2])
        if sql == 'BEGIN IMMEDIATE':
            self.execute('START TRANSACTION')
            return self.execute('SELECT Id_Ferreteria FROM Ferreteria ORDER BY Id_Ferreteria LIMIT 1 FOR UPDATE')
        self.process.stdin.write(json.dumps([sql, parameters]) + '\n')
        self.process.stdin.flush()
        return Result(*self._receive())

    def commit(self):
        self.execute('COMMIT')

    def __enter__(self):
        return self

    def __exit__(self, exc_type, *_):
        self.execute('ROLLBACK' if exc_type else 'COMMIT')

    def close(self):
        self.process.stdin.close()
        self.process.stdout.close()
        self.process.wait()


@contextmanager
def install(conn, directory):
    if conn.execute("SELECT GET_LOCK(CONCAT(DATABASE(), ':ferremax-install'), 30)").fetchone()[0] != 1:
        raise RuntimeError('No se pudo bloquear la instalacion de FerreMax.')
    try:
        tables = {row[0].lower() for row in conn.execute('SHOW TABLES')}
        if not tables:
            run_script(conn, directory / 'ferremax.sql')
        if 'cobro_pos' not in tables:
            run_script(conn, directory / 'ferremax_web.sql')
        yield
    finally:
        conn.execute("SELECT RELEASE_LOCK(CONCAT(DATABASE(), ':ferremax-install'))")


def run_script(conn, path):
    lines = path.read_text(encoding='utf-8-sig').splitlines()
    sql = '\n'.join(line for line in lines if not line.lstrip().startswith(('--', '/*!')))
    for statement in sql.split(';'):
        if statement.strip():
            conn.execute(statement.strip())
