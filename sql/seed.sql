-- Seed data: derived from onahjonah.xyz portfolio and the dashboard work.
-- Run after schema.sql.

-- ----------------------------------------------------------------------
-- Profile: skill weights weighted by how prominently they appear in your work.
-- Higher weight = stronger evidence in your portfolio.
-- ----------------------------------------------------------------------
INSERT INTO profile
  (full_name, headline, skills, domains, seniority, years_exp,
   location_pref, timezone, salary_floor, blocked_terms, blocked_companies)
VALUES (
  'Jonah Onah',
  'Senior Software Developer · Python/Django Backend Engineer',
  JSON_OBJECT(
    'python',      3.0,
    'django',      3.0,
    'django rest', 2.5,
    'postgresql',  2.5,
    'postgis',     2.0,
    'rest api',    2.0,
    'docker',      2.0,
    'aws',         1.5,
    'react',       1.5,
    'vue',         1.0,
    'flutter',     1.0,
    'fastapi',     1.5,
    'celery',      1.5,
    'redis',       1.0,
    'mysql',       1.0,
    'javascript',  1.0,
    'typescript',  1.0,
    'paystack',    1.5,
    'stripe',      1.0,
    'tdd',         1.5,
    'cpanel',      1.0,
    'nginx',       1.0,
    'linux',       1.0
  ),
  JSON_ARRAY('agritech','edtech','civic','fintech','health','geospatial','nonprofit','government'),
  'senior',
  10,
  'remote-emea',
  'Africa/Lagos',
  40000,
  JSON_ARRAY(
    'us only', 'usa only', 'must be located in the us',
    'us citizen', 'requires security clearance',
    'on-site only', 'onsite only', 'hybrid only'
  ),
  JSON_ARRAY()
);

-- ----------------------------------------------------------------------
-- Sources: V1 starts with three, then we add. Disabled rows are placeholders
-- for sources Phase 4 will turn on.
-- ----------------------------------------------------------------------
INSERT INTO sources (code, name, fetcher_class, endpoint, enabled) VALUES
  ('wwr_backend',   'We Work Remotely · Back-End',
   'DjangoDesk\\Fetchers\\WeWorkRemotelyFetcher',
   'https://weworkremotely.com/categories/remote-back-end-programming-jobs.rss', 1),

  ('python_org',    'Python.org Jobs',
   'DjangoDesk\\Fetchers\\PythonOrgFetcher',
   'https://www.python.org/jobs/feed/rss/', 1),

  ('remotive',      'Remotive (Software Dev)',
   'DjangoDesk\\Fetchers\\RemotiveFetcher',
   'https://remotive.com/api/remote-jobs?category=software-dev&limit=50', 1),

  ('django_jobs',   'Django Project Job Board',
   'DjangoDesk\\Fetchers\\DjangoProjectFetcher',
   'https://www.djangoproject.com/rss/community/jobs/', 0),

  ('builtwithdjango', 'Built with Django',
   'DjangoDesk\\Fetchers\\BuiltWithDjangoFetcher',
   'https://builtwithdjango.com/jobs/feed/rss/', 0),

  ('working_nomads', 'Working Nomads',
   'DjangoDesk\\Fetchers\\WorkingNomadsFetcher',
   'https://www.workingnomads.com/api/exposed_jobs/?category=development', 0);
