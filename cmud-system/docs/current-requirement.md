


requirement for student bill
==============================

Student Bill -- done
    -create a student payment menthod  currently for cash and mobile banking
              - Two types of payment  a. tution b. other expenses
              - A button in header open a dialog box that create all type of payment(tution and other)
              - The payment creation has two type a. cash and b. mobile banking 
    -searchpayment record
            -user can seartch payment record by name or student id and particular date
            -for default on the screen it show latest 15 record + a pagination
    -Update student payments to support Cash and Mobile Banking (bKash). For bKash, require and store the payer’s phone number and transaction ID. Since the bKash API is not implemented, save those payments with an unverified/pending verification status; do not mark them verified. Keep the design extendable to other mobile banking providers later. Follow the existing module architecture and conventions, use Form Requests, Services, and Pest tests, and do not run database migrations.


    - Now i am planing  to update the ui(don't  implement backend) on the /billings/student-bill on page header add a button that open a dialog box that create both payment other expenses(billing + payment same time), the both form take student id with verification staus, show payment method currently we support mobile banking and cash, for mobile banking we support bkash(check box). for mobile bangkin it take payer number, transection id  with verification status(after enring the trasection id it auto all the api then verify it) currenlt just add unverified. then crearte the bill, and we can print any bill. now analyze i what i want then updaqte the UI. 

    - Find the billing portion only only contain search bar(take student id or name), date with search button with get information for particular branch data(super admin can have all branch data)

    - User policy a particular branch employee only can access billing for aprticular branch billing data except the super admin(have full access)


    - remove Student charge, select on mobile banking on the bkash box the add transection id inputfileld + a pill for status(varified or unvaried) i hope u understand


Intitude Other Bill -- done
I want to add another page under the billing "Institude Other Bill"
this page purpose is creating custom bill from the institude(the bill actually paid by other body). 
   - there is a table for institude other income bill
   - just make api for crud for that table
   - and make ui the can create a custom input and make custon json + add a total bill and sent to api
   - user create a fileld for the bill item  and price 
   - table has column to store json object so ui geenrate the json object and filled to table with total billed
   - on ui during the bill creation ui capable of calculation the total bill 
   - the bill can be printable with well organize foramte
   - page contain all other bill record with pagination
   - user can search old bill by a date

now make the backend and frontend, for the backend in finance module (use a particular folder to put all files related to backend on every folder service, controller,request etc..), the folder name should be InstitudeOtherBill
the ui should have three portion header - contain a button that open a dialog box that create bill, search/filder portion that that contain a search bar(take the bliing id) and a date + button strigger the search, the registry show the billing list with view and printable option with this user can print the bill properly.

Academy

Certificate mangement
 - this page only job is findout eligible candidate for the cerficate and 
  chnage the status like issued, delivered, 
 - maintain the application for reissue certificate,




Curse Page
 - 

 
Examcontroll page
 - user can search students by name,id
 - user can find students list for a particular curse batch
 - admin user can update the student exam status like eligible for exam, sbmitted paper, pending for result, passed, failed, retake etc..
 - admin can't issue the exam eligibility if the student didn't complete the curse duration.(batch has curse duration)




 Test Case scenerio for student life cycle:
 ============================================
 1. a stedent enrolled a advance curse has  semister to finish
 2. a student 1 semister and eligible for 1 semister certificate
 3. a student finished 3 semister and eleigible for final certificate
 4. a student enrolled a curse bt finished curse the exceed the palnned duration
 5. a student enrolled a curse finishe in the vilidation period
 6. a studet exceed the validation period
 



 page need to be updated
 =======================



 /academy/students/admission

1. make sure all inputfiled should follow proper data structure,(string,number etc...), also make there the backend request should prevent sql injection vulnarable




/academy/students/enrollment

1. enrollment page should not have a branch bcz while user entered the student id the ui should auto detect the student branch use it for enrollment no need to add student branch manually

2. make sure the backend service properly appllied withut any anomali as well as with frontend


3. check after enrolled with initail payment the record is added to student payment

4. the curse should apear for student based on the student branch, i mean if a student belongs to a particular branch then 
the the apear curse would be available fo that particular branch
anlso available batch for that particular branch

5. test the curse,branch work proprly on the enrollment




/academy/manage/batches
1. a curse batch shpoul belongs to a single branch so after assign a curat batch to a particular branch, the branch can't be chnage. 

2. remember is user assign to a particular branch(except super user) can only assign a batch for the branch the user assigned on 




/academy/manage/courses

1. a curse should assign on multiple branches, added the branch or remove the branch the curse is assigned.

2. curse has multiple semister or one semister user add module or remove the module on the curse semister

3. while i adding curse user should also able to add branches the curse will be available
(a curse can be taken on multiple branches)

4. curse price not working, the curse update should also consider the price update 


/academy/manage/subjects

1. description input filed should bigger(text area)


/academy/manage/teachers

- all ok


/academy/students/exam-control

1. on that page the user assign a particular student 
exam status manually is teh student passed, or failed, not eleigible etc.. considering the student information
  - like pay the tution
  - complete the period (semister period etc...)

2. on that page the folow is simple the user find the list of 
students or single student based on the id, name, batch and update the exam status of the student thats all.


the flow of student exam record to system
-------------------------------------------
student admited -> completete the duration + full fill the payment -> eligible for exam -> user manually update the exam statuds of the student -> eligibile for certificate

Exam controll 
 - there are two type of cures 1. has single semister(a particular duration) and has validity 2. a curse has multiple semister
 - the multiple semister curse some semister offer certificate
 - single semister curse has a final certrificate with the samister
 - the last semister has final offer certificate.


workflow of exam status
==========================
exam and certifficate is all for a enrollment
1. user namually change the exam status manually without any restriction (user check the student record manually) also update the student_stage_histories automatically for author(leter used for audit)

2.  student exam status should be not reversable, if a student failed then the student status can't be eligible, for failed student the re take option will be added

3. Exam and the cerficate shoul issued semister wise(is a semiter required certificate) then 
   Exam controll and Certificater should be charges
   





- need analyze the database structure that related with exam

- need a ui (planing which things will place where)

- make backend services based on database and ui

- implenment the api with frontent

=======================================

seeder data
- create some dummy student who enrolled some curese and complete the duration
- elegible for exam, some passed the exam so i can test eh exam controll and certificate module



academy/certificates

1. after passing the exam student is eligible for the certiicate

2. user make the certificate within 15 days after passed the examination

3. and the certificate delivery record should be recorder on entry

4. if user reissue a cerficate a the student should pay a bill then a reissue certificate option will be available the resiisued and delivery status will be recorder

- need analyze the database structure that related with certificate

- need a ui (planing which things will place where)

- make backend services based on database and ui

- implenment the api with front ent



Passed → Issued → Delivered → Reissue requested → Staff reviews records → Approved → Reissued → Delivered



certificate page backend

- all passed student are eligible for the certificate, so user can see all student with pagination who are passed the exam. 

- on the certicate issue, user can view the student enrollment(total curse fee, total paid, exam status, curse start and end date i mean when the student enrolled and when the user finished, first certificate delivered with date, if reissue then show both ceritificate delivered record, etc... ) so the user can issue a certificate. 

- add issue and delivere status to a certificate
- can add reissued, delivered for a certificate





/inventory
==============
- present all information related to inventory all resourses recor, stock management(how many stock removed or added)
- add or remove option assets/resourse option so user can add or remove any stock(api fetures which should use other features i hope u udnerstand)
- use can see the movement of the inventory, like a asset movr frpm where one branch to another or other source etc...

## New update chnages
1. user should entry entrollment id manually without generating it automatically by the system(duplicate must be check)

2. no need for student id , we use student phone number as unique identity for student

3. on the search bar we can find student by phone number, name, bmdc, by curse batch


#dashborad
 - ui shoul follow standarf ui/ux design 
 - make ui look professional the go with the business(medical training intitude) 
 - Top of the page (Header): on the ui user can see 1.Total Number of Ongoing Enrollment(bigger and bold of all information) 2. Total Teacher(running) 3. Ttoal stuff 3. total active curses 4. new enrollment(perday)
 - a grap chart(curvy frequecy) for Admission alalytics, Number of Student(Y axis) vs Time(we can see chart based on weekly, monthy, yearly, max all data), time axis(x asis)unit coult be day(mweek,month), week(for year), for max u decide
 - also a Frequecy graph chart for Revenue vs Time(follow the same structure as for Admission alalytics)
 - u can use third party library(rect) for make this complex ui
 Thats all 

#institude billing controll
based on the our current databse develop the backend for the institude billing controll(use a separate folder to make 
it looks cleaner) i hope u understannd
 - user can add new category of intitude billing
 - user can add billing item on a paricular categor
 - user can update a billing item without removing the old item price(every update of item price is recorded)
 - after making the api then implement it  with ui





2. Complete the setting portion(pending...)

# usercontroll page
 - admin can assign different user differetn page
 - page access could be limiter
 - we can restrict api route as well the frontend route
 - we need to scan all apit route(crud - which user got which access)



# Institude setting page
1. Branch Management

2. Institudete Infromation

3. 



# profile
  - update email address
  - name,pass, image etc...


## insitude payment Method
1. mobile banking
  - Bkash
  - Nagad

2. Bank transfer
   - references(transection id, ac no, holder name etc..)
   - note

3. Cash payment

# mobile banking
3. Bkash Payment integration
  - make different folder or module that take phone no from the databse
  - learn how to implement bkash gate way to verified trnajection id and pyment amaount

# the development strategy for making mobile payment api integration
 - a separate folder for mobile banking
 - make a folder name bkash payment, this servide take a trxid, ammount ans return the varification status

 payment request -> bakennd take request -> bakash api -> respose to system -> verify the payment with bkash response -> return a respose to ui -> send the data to system api -> system verify the payment then enrty to database -> return a success ro failurerespose.





# baksh dummy trx id
01929918378
otp 123456
pin 12121


TR0011SXAxFXE1796901030660
trx: DLA90QK58P
1000 tk

TR0011ioThciC1796901418721
trx: DLA40QK59Y
1500.00


TR0011kpx7BxM1796901547034
DLA20QK5AQ
500









4. Dashborad

6. Uaser Access control module
   
   our module list where we apply user access control
    - Academy
    - Finance
    - Security
    - Institute 
    - setting

- making a permission list based on pages and module

there are 4 parts for development the user accesscontrol
  1. listing down all permission based on pages and module
  2. make a module that handle the user accesscontrol(assign or reassign user access update the database)
  3. each route check the user has permission then provide data
  4. organize the ui so the ui provide the view based on the user access








the userAccessControl page and backend only for super admin so protect all for usr access control module, also 


the pages  ui should be updated based on user permission 

Dashboard
Academy- Students
- Admission
- Courses
- Batches
- Modules & subjects
- Teachers
- Exam Control
- Certificates
- Class routine

Staff (shown as “Stuff” in the sidebar)
Income- Student payment
- Institute Other Bill
- Academic Finance Control

Expenditure- Institute bill
- Institute Billing Control

Inventory


Finance- Student revenue
- Student Revenue
- Institute expenditure

Settings- Profile
- Institute
- User Control (active superadmins only)

--------------------------- done


5. Finicial Audit(report)

  - expendeture report using head, date range
  - income report uing head date range
  - daily transectionreport with income and expense
  - Income vs expence 


# ADMU curse
 - add a student flage for admu(
  if a student admission with check admu the student got 3 enrollment + 5 certificate in total
 )
      - student got 3 enrollment 
      - 2 certificate for dmu, 2 certificate for two admvance curse and 1 certificate
        for admu(it is only for admu and has not examrequired, i eman if a student complete those 3 curse he got a certificate for the completing admu) admu = dmu + 2 admvance curse
      - so we need to create 1. a curse name admu that has no exam requirement, bt has a certificate a student completing the dmu + 2 advance curse we can issue the final certificate


 # finance report
  - voucher head category, only head
  - same for expendeture, incomne
  - date wise filter, day week and moth yeader and custom date rtange
  - download report in csv or pdf, direct printable(pdf)
  - income vs expendeture, total revenue year,month,week and day
  - fiter should include all branch and particular branch as well


1. Income Vs Expense
   - 


2. Expenses 

3. Student revenue
ucan download the report pdf,csv and printable(with nice formation)   
There are two page
 student revenue 
   - show the total income by category like tution
   - also show the other bill of student(student bill category)
   - and at bellow show the all total revenue (Income)
   - show transection with categroy tution, other bill category like that
   - we can use the filter by branch, custom date range, 
 student transection 
   - student revenue all transection recport
   - filter by branch, date range,day, week, month, year 




# certificate management
===========================
 1. certificate controller
 2. certificate tempalte print 

# certificate controller:
 - user can upload certificate by curse name
 - replace uploaded certificate
 - View the certificate tempalte
 - while add new teplate also add the place holder information
    ({place holder label})
 - user can add multiple certificate teplate to a specific curse
 - there is a two type of certificate 1. default academic certificate(a curse must atleast one) 2. extended certificate(testimony, transcript, provisional)


 # certificate template print
  - user can select mutiple certicate that under the student enrollment & print certificate

  - user can see the preview of a certificate with student and enrollment infornmation

  - the rules is if a certificate is delivered it can't be print again, it must be reissued



     