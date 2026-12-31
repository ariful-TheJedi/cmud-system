
## installation manual

### Set up the application

1. Install PHP 8.3+, Composer, Node.js, and your chosen database server. Clone the repository and open a terminal in the project folder.
2. Install dependencies and create the environment file:

   ```powershell
   composer install
   Copy-Item .env.example .env
   ```

3. Edit `.env` with your database connection details, then generate the app key:

   ```powershell
   php artisan key:generate
   ```

4. Create the database (if your database server requires it), then create the tables and seed the system setup configuration:

   ```powershell
   php artisan migrate
   php artisan db:seed --class="Database\Seeders\Setup\SetupSeeder"
   ```

   This creates permission definitions and, for institutes already present, default payment methods. It does not load dummy data.

5. Create the first super-admin interactively:

   ```powershell
   php artisan db:seed --class="Database\Seeders\Setup\InitialSuperAdminSeeder"
   ```

   Enter the admin name, email, and password when prompted. Then sign in and add the institute, branches, courses, and other authentic data through the application. After creating an institute, run the setup seeder again to add its default payment methods.

6. Install and build the frontend assets, then start the local server:

   ```powershell
   npm install
   npm run build
   php artisan serve
   ```

`DummyData` seeders are optional development/demo data. They are not run by the setup steps above.
