FROM python:3.12-slim
RUN pip install --no-cache-dir pymysql ldap3
COPY sync.py /
CMD ["python", "/sync.py"]
