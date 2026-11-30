pipeline {
  agent any

  environment {
    IMAGE                = 'mustikaningrum/dompetku'
    COMPOSE_PROJECT_NAME = 'dompetku'
    APP_URL              = 'http://localhost:8000'
  }

  options {
    disableConcurrentBuilds()
    buildDiscarder(logRotator(numToKeepStr: '20'))
    timestamps()
  }

  parameters {
    booleanParam(name: 'DEMO_GAGAL', defaultValue: false,
      description: 'Centang = simulasi bug: pengecekan saldo transfer dimatikan, test aturan bisnis QA harus gagal dan deploy diblok. Kosongkan = jalan normal sampai deploy.')
  }

  stages {
    stage('Checkout') {
      steps {
        checkout scm
        script {
          env.TAG = bat(script: '@git rev-parse --short HEAD', returnStdout: true).trim()
          if (params.DEMO_GAGAL) {
            currentBuild.description = 'Demo gagal-pulih: bug saldo disuntikkan (harus gagal)'
          }
        }
        echo "Commit: ${env.TAG}"
      }
    }

    stage('Test') {
      steps {
        script {
          // 0) Demo gagal-pulih (parameter DEMO_GAGAL): matikan pengecekan saldo HANYA di workspace Jenkins.
          //    Repo GitHub tidak berubah; checkout di build berikutnya mengembalikan kode asli.
          //    Test aturan bisnis QA (WalletBusinessRuleTest) harus menangkap bug ini.
          if (params.DEMO_GAGAL) {
            powershell '''
              $f = 'app/Http/Controllers/Api/WalletController.php'
              $src = [IO.File]::ReadAllText($f)
              $old = 'if ($sender->balance < $request->amount)'
              if (-not $src.Contains($old)) { throw 'Baris pengecekan saldo tidak ditemukan' }
              [IO.File]::WriteAllText($f, $src.Replace($old, 'if (false /* DEMO_GAGAL: cek saldo dimatikan */)'))
              Write-Host 'DEMO_GAGAL: pengecekan saldo transfer dinonaktifkan di workspace Jenkins'
            '''
          }

          // 1) Build target test: Dockerfile (bagian Container) menjalankan PHPUnit saat build
          //    dengan php artisan test --log-junit. Build gagal = ada test yang gagal.
          def status = bat(returnStatus: true, script: 'docker build --target test -t dompetku-test:%BUILD_NUMBER% .')

          // 2) Test lolos -> ambil laporan JUnit XML dari image test untuk plugin JUnit
          bat 'if not exist test-results mkdir test-results'
          if (status == 0) {
            bat 'docker create --name dompetku-test-%BUILD_NUMBER% dompetku-test:%BUILD_NUMBER%'
            bat(returnStatus: true, script: 'docker cp dompetku-test-%BUILD_NUMBER%:/var/www/html/storage/logs/junit.xml test-results\\junit.xml')
            bat(returnStatus: true, script: 'docker rm -f dompetku-test-%BUILD_NUMBER%')
            bat(returnStatus: true, script: 'docker rmi dompetku-test:%BUILD_NUMBER%') // bersihkan image test agar disk tidak penuh
          }

          // 3) Quality gate: test gagal -> pipeline berhenti di sini, image tidak dibuat
          if (status != 0) {
            error "Test gagal saat docker build --target test (exit code ${status}). Lihat Console Output untuk test yang gagal."
          }
        }
      }
      post {
        always {
          // JUnit plugin: hasil test tampil di halaman build (Test Result) + grafik tren
          junit allowEmptyResults: true, testResults: 'test-results/junit.xml'
        }
      }
    }

    stage('Build Image') {
      steps {
        bat 'docker build --target production -t %IMAGE%:%TAG% -t %IMAGE%:latest .'
      }
    }

    stage('Push Image') {
      steps {
        withCredentials([usernamePassword(credentialsId: 'dockerhub-credentials',
                         usernameVariable: 'DH_USER', passwordVariable: 'DH_PASS')]) {
          bat 'echo|set /p="%DH_PASS%" | docker login -u %DH_USER% --password-stdin'
          bat 'docker push %IMAGE%:%TAG%'
          bat 'docker push %IMAGE%:latest'
        }
      }
    }

    stage('Backup DB') {
      steps {
        withCredentials([file(credentialsId: 'dompetku-env', variable: 'ENV_FILE')]) {
          bat 'copy /Y "%ENV_FILE%" .env'
        }
        bat 'if not exist backups mkdir backups'
        script {
          def dbId = bat(script: '@docker compose ps -q db', returnStdout: true).trim()
          if (dbId) {
            bat 'docker compose exec -T db sh -c "mysqldump -uroot -p$MYSQL_ROOT_PASSWORD $MYSQL_DATABASE" > backups\\backup-%BUILD_NUMBER%.sql'
            echo "Backup tersimpan: backups/backup-${env.BUILD_NUMBER}.sql"
          } else {
            bat 'echo DB belum berjalan (deploy pertama), backup dilewati > backups\\backup-%BUILD_NUMBER%.txt'
          }
        }
        archiveArtifacts artifacts: 'backups/*', fingerprint: true
      }
    }

    stage('Migrate') {
      steps {
        bat 'docker compose pull app'
        bat 'docker compose up -d --wait db'
        bat 'docker compose run --rm --pull never app php artisan migrate --force'
      }
    }

    stage('Deploy') {
      steps {
        bat 'docker compose up -d --no-build'
        bat 'docker compose ps'
      }
    }

    stage('Smoke Test') {
      steps {
        powershell '''
          $ok = $false
          for ($i = 1; $i -le 12; $i++) {
            try {
              $r = Invoke-WebRequest -Uri "$env:APP_URL/health" -UseBasicParsing -TimeoutSec 5
              if ($r.StatusCode -eq 200) { Write-Output $r.Content; $ok = $true; break }
            } catch { }
            Write-Output "Menunggu aplikasi siap... ($i/12)"
            Start-Sleep -Seconds 5
          }
          if (-not $ok) { Write-Error "Smoke test GAGAL: /health tidak menjawab 200"; exit 1 }
          Write-Output "Smoke test OK: /health menjawab 200"
        '''
      }
    }
  }

  post {
    success {
      echo "Pipeline sukses: ${env.IMAGE}:${env.TAG} ter-deploy dan lolos smoke test"
    }
    failure {
      echo 'Pipeline gagal: cek stage yang merah di Stage View dan Console Output'
    }
    always {
      bat 'if exist .env del /f /q .env'
      bat(returnStatus: true, script: 'docker logout')
    }
  }
}
