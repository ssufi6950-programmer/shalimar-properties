<?php
declare(strict_types=1);
namespace SmpApi;
if (!defined('SMP_API_BOOTSTRAPPED')) { http_response_code(404); exit; }

/** Read-only agency transaction detail: booking parties for sales and check-ins for rent. */
final class AgencyPerformanceController
{
    private const MAX_PAGE_SIZE = 100;

    private static function id($value, string $field, bool $zero = false): string
    {
        $pattern = $zero ? '/\A(?:0|[1-9][0-9]{0,17})\z/D' : '/\A[1-9][0-9]{0,17}\z/D';
        if (!is_string($value) && !is_int($value)) throw new CustomerApiFailure('invalid_request', 'Invalid '.$field.'.', 400);
        $value = (string)$value;
        if (!preg_match($pattern, $value)) throw new CustomerApiFailure('invalid_request', 'Invalid '.$field.'.', 400);
        return $value;
    }

    private static function optional(array $columns, string $column, string $alias): string
    {
        return isset($columns[$column]) ? 'b.`'.$column.'` AS `'.$alias.'`' : 'NULL AS `'.$alias.'`';
    }

    private static function period(): array
    {
        $timezone=new \DateTimeZone('Asia/Karachi');$today=new \DateTimeImmutable('today',$timezone);
        $fromRaw=$_GET['date_from']??$today->modify('first day of this month')->format('Y-m-d');
        $toRaw=$_GET['date_to']??$today->format('Y-m-d');
        $parse=static function($value)use($timezone){if(!is_string($value)||!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D',$value))return null;$date=\DateTimeImmutable::createFromFormat('!Y-m-d',$value,$timezone);return $date&&$date->format('Y-m-d')===$value?$date:null;};
        $from=$parse($fromRaw);$to=$parse($toRaw);
        if(!$from||!$to||$from>$to||$to>$today||(int)$from->diff($to)->format('%a')>731)throw new CustomerApiFailure('invalid_request','Enter a valid date range of no more than two years ending today or earlier.',400);
        return [$from->getTimestamp(),$to->modify('+1 day')->getTimestamp(),$fromRaw,$toRaw];
    }

    private static function checkinEpochSql(): string
    {
        return "CASE
            WHEN TRIM(c.date) REGEXP '^[1-9][0-9]{0,11}$' THEN CAST(TRIM(c.date) AS UNSIGNED)
            WHEN (c.date IS NULL OR TRIM(c.date) IN ('','0'))
                AND TRIM(c.start_date) REGEXP '^(0[1-9]|[12][0-9]|3[01])-(0[1-9]|1[0-2])-[1-9][0-9]{3}$'
                AND CAST(SUBSTRING(TRIM(c.start_date),1,2) AS UNSIGNED)<=DAY(LAST_DAY(STR_TO_DATE(CONCAT('01-',SUBSTRING(TRIM(c.start_date),4)),'%d-%m-%Y')))
                THEN TIMESTAMPDIFF(SECOND,CAST('1970-01-01 00:00:00' AS DATETIME),STR_TO_DATE(TRIM(c.start_date),'%d-%m-%Y'))-18000
            WHEN (c.date IS NULL OR TRIM(c.date) IN ('','0'))
                AND TRIM(c.start_date) REGEXP '^[1-9][0-9]{3}-(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$'
                AND CAST(SUBSTRING(TRIM(c.start_date),9,2) AS UNSIGNED)<=DAY(LAST_DAY(STR_TO_DATE(CONCAT(SUBSTRING(TRIM(c.start_date),1,7),'-01'),'%Y-%m-%d')))
                THEN TIMESTAMPDIFF(SECOND,CAST('1970-01-01 00:00:00' AS DATETIME),STR_TO_DATE(TRIM(c.start_date),'%Y-%m-%d'))-18000
            ELSE NULL END";
    }

    /** Batch aggregate mode keeps the public dashboard to one bounded request per ERP. */
    private static function summaries(): void
    {
        try {
            $raw=$_GET['agency_ids']??null;
            if(!is_string($raw)||$raw===''||strlen($raw)>2000)throw new CustomerApiFailure('invalid_request','agency_ids must be a comma-separated list.',400);
            $values=explode(',',$raw);
            if(count($values)>100)throw new CustomerApiFailure('invalid_request','At most 100 agency IDs may be requested.',400);
            $ids=[];foreach($values as$value){$id=self::id($value,'agency_ids');if(isset($ids[$id]))throw new CustomerApiFailure('invalid_request','agency_ids must not contain duplicates.',400);$ids[$id]=$id;}
            $ids=array_values($ids);
            $purpose=$_GET['listing_purpose']??'all';
            if(!is_string($purpose)||!in_array($purpose,['all','sale','rent'],true))throw new CustomerApiFailure('invalid_request','listing_purpose must be all, sale or rent.',400);
            $includeDaily=$_GET['include_daily']??'0';
            if(!is_string($includeDaily)||!in_array($includeDaily,['0','1'],true))throw new CustomerApiFailure('invalid_request','include_daily must be 0 or 1.',400);
            [$periodStart,$periodEnd,$dateFrom,$dateTo]=self::period();
            $db=new CustomerDatabase(true);$db->requireColumns('agency',['id','name']);
            $marks=implode(',',array_fill(0,count($ids),'?'));
            $agencies=$db->select('SELECT id,name FROM agency WHERE id IN ('.$marks.')',$ids);
            if(count($agencies)!==count($ids))throw new CustomerApiFailure('agency_not_found','One or more agencies were not found in this ERP.',404);
            $byAgency=[];foreach($agencies as$row)$byAgency[(string)$row['id']]=['agency_id'=>(string)$row['id'],'agency_name'=>(string)$row['name'],'sales_bookings'=>$purpose==='rent'?null:0,'sales_transactions'=>$purpose==='rent'?null:0,'sale_party_entries'=>$purpose==='rent'?null:0,'sales_worth'=>$purpose==='rent'?null:'0.00','rentals'=>$purpose==='sale'?null:0];
            if($purpose!=='rent'){
                $db->requireColumns('pro_payment_booking',['id','property_id','sale_type','locked','transfer_date','final_rate']);
                $db->requireColumns('dealer_log',['id','booking_id','credit_ledger_id','dealer_related_to']);
                $db->requireColumns('ledger',['id','agency','name']);
                $rows=$db->select(
                    'SELECT attributed.agency_id,COUNT(*) AS booking_count,SUM(attributed.party_rows) AS party_rows FROM ('
                    .' SELECT l.agency AS agency_id,b.id AS booking_id,COUNT(*) AS party_rows'
                    .' FROM pro_payment_booking b JOIN dealer_log d ON d.booking_id=b.id JOIN ledger l ON l.id=d.credit_ledger_id'
                    .' WHERE l.agency IN ('.$marks.') AND d.dealer_related_to IN (\'buyer\',\'seller\')'
                    .' AND b.sale_type IN (\'sale\',\'resale\') AND b.transfer_date>=? AND b.transfer_date<? AND b.final_rate IS NOT NULL'
                    .' GROUP BY l.agency,b.id'
                    .') attributed GROUP BY attributed.agency_id',array_merge($ids,[$periodStart,$periodEnd])
                );
                foreach($rows as$row){$key=(string)$row['agency_id'];if(isset($byAgency[$key])){$byAgency[$key]['sales_bookings']=(int)$row['booking_count'];$byAgency[$key]['sales_transactions']=(int)$row['booking_count'];$byAgency[$key]['sale_party_entries']=(int)$row['party_rows'];}}
                // Mirror agency-worth-report.php: full final_rate is credited to each agency
                // represented on buyer/seller dealer rows. Collapse repeated rows within one
                // agency/booking so one agency cannot inflate its value from duplicate dealers.
                $worthRows=$db->select(
                    'SELECT attributed.agency_id,CAST(SUM(attributed.booking_worth) AS DECIMAL(24,2)) AS sales_worth FROM ('
                    .' SELECT l.agency AS agency_id,b.id AS booking_id,MAX(CAST(b.final_rate AS DECIMAL(24,2))) AS booking_worth'
                    .' FROM pro_payment_booking b JOIN dealer_log d ON d.booking_id=b.id JOIN ledger l ON l.id=d.credit_ledger_id'
                    .' WHERE l.agency IN ('.$marks.') AND d.dealer_related_to IN (\'buyer\',\'seller\')'
                    .' AND b.sale_type IN (\'sale\',\'resale\') AND b.transfer_date>=? AND b.transfer_date<?'
                    .' AND b.final_rate IS NOT NULL GROUP BY l.agency,b.id'
                    .') attributed GROUP BY attributed.agency_id',array_merge($ids,[$periodStart,$periodEnd])
                );
                foreach($worthRows as$row){$key=(string)$row['agency_id'];if(isset($byAgency[$key]))$byAgency[$key]['sales_worth']=(string)$row['sales_worth'];}
            }
            if($purpose!=='sale'){
                $columns=$db->columns('m_check_in');$configured=ApiEnvironment::get('SMP_API_RENT_AGENCY_COLUMN');$agencyColumn=null;
                if($configured!==''){if(!in_array($configured,['agency_id','agency'],true))throw new CustomerApiFailure('rent_schema_unavailable','Rental agency configuration is invalid.',503);if(isset($columns[$configured]))$agencyColumn=$configured;}
                else foreach(['agency_id','agency']as$candidate)if(isset($columns[$candidate])){$agencyColumn=$candidate;break;}
                $db->requireColumns('m_check_in',['id','property_no','status','locked','date','start_date']);
                $eventAt=self::checkinEpochSql();
                if ($agencyColumn !== null) {
                    $rows=$db->select('SELECT c.`'.$agencyColumn.'` AS agency_id,COUNT(*) AS rental_count FROM m_check_in c WHERE c.`'.$agencyColumn.'` IN ('.$marks.') AND '.$eventAt.'>=? AND '.$eventAt.'<? GROUP BY c.`'.$agencyColumn.'`',array_merge($ids,[$periodStart,$periodEnd]));
                } else {
                    if ($configured !== '') {
                        throw new CustomerApiFailure('rent_schema_unavailable', 'The configured ERP check-in agency field is unavailable.', 503);
                    }
                    $db->requireColumns('check_in_commission', ['checkin_id', 'agency_id']);
                    $rows = $db->select(
                        'SELECT r.agency_id, COUNT(DISTINCT c.id) AS rental_count'
                        .' FROM check_in_commission r JOIN m_check_in c ON c.id=r.checkin_id'
                        .' WHERE r.agency_id IN ('.$marks.') AND '.$eventAt.'>=? AND '.$eventAt.'<? GROUP BY r.agency_id',
                        array_merge($ids, [$periodStart, $periodEnd])
                    );
                }
                foreach($rows as$row){$key=(string)$row['agency_id'];if(isset($byAgency[$key]))$byAgency[$key]['rentals']=(int)$row['rental_count'];}
            }
            $dailySales=null;
            $dailyEnabled=false;
            if($includeDaily==='1'&&$purpose!=='rent'&&ApiEnvironment::get('SMP_API_AGENCY_PERFORMANCE_DAILY_ENABLED')==='true'){
                $db->requireColumns('pro_payment_booking',['id','sale_type','transfer_date','final_rate']);
                $dailyRows=$db->select(
                    'SELECT attributed.pkt_day,COUNT(*) AS sales_transactions,CAST(SUM(attributed.booking_worth) AS DECIMAL(24,2)) AS sales_worth FROM ('
                    .' SELECT l.agency AS agency_id,b.id AS booking_id,FLOOR((b.transfer_date+18000)/86400) AS pkt_day,'
                    .' MAX(CAST(b.final_rate AS DECIMAL(24,2))) AS booking_worth'
                    .' FROM pro_payment_booking b JOIN dealer_log d ON d.booking_id=b.id JOIN ledger l ON l.id=d.credit_ledger_id'
                    .' WHERE l.agency IN ('.$marks.') AND d.dealer_related_to IN (\'buyer\',\'seller\')'
                    .' AND b.sale_type IN (\'sale\',\'resale\') AND b.transfer_date>=? AND b.transfer_date<? AND b.final_rate IS NOT NULL'
                    .' GROUP BY l.agency,b.id,FLOOR((b.transfer_date+18000)/86400)'
                    .') attributed GROUP BY attributed.pkt_day ORDER BY attributed.pkt_day ASC',array_merge($ids,[$periodStart,$periodEnd])
                );
                $dailySales=[];
                foreach($dailyRows as$row){
                    $day=(int)$row['pkt_day'];
                    $dailySales[]=['date'=>gmdate('Y-m-d',$day*86400),'sales_transactions'=>(int)$row['sales_transactions'],'sales_worth'=>(string)$row['sales_worth']];
                }
                $dailyEnabled=true;
            }
            JsonResponse::send(200,['api_version'=>'v1','report_version'=>2,'listing_purpose'=>$purpose,'date_from'=>$dateFrom,'date_to'=>$dateTo,'summaries'=>array_values($byAgency),'daily_sales'=>$dailySales,'daily_sales_enabled'=>$dailyEnabled,'fetched_at'=>gmdate('Y-m-d\TH:i:s\Z')]);
        }catch(CustomerApiFailure$error){JsonResponse::send($error->status,['error'=>['code'=>$error->errorCode,'message'=>$error->getMessage()]]);}
        catch(\Throwable$error){error_log('[SMP API] Agency performance summary unavailable type='.get_class($error));JsonResponse::send(503,['error'=>['code'=>'agency_performance_unavailable','message'=>'Agency performance data is temporarily unavailable.']]);}
    }

    public static function page(): void
    {
        if(!array_key_exists('agency_ids',$_GET)){
            JsonResponse::send(200,[
                'status'=>'ok',
                'api_version'=>'v1',
                'endpoint'=>'agency-performance',
                'authentication'=>'not_required',
                'data_scope'=>'aggregate agency totals only',
                'usage'=>[
                    'method'=>'GET',
                    'required'=>'agency_ids (comma-separated)',
                    'optional'=>'listing_purpose=all|sale|rent, date_from=YYYY-MM-DD, date_to=YYYY-MM-DD',
                    'example'=>'?agency_ids=1,2&listing_purpose=sale&date_from=2026-11-01&date_to=2026-11-21',
                ],
            ]);
        }
        self::summaries();
        return;
        // Detail mode intentionally remains unreachable: this public endpoint exposes aggregates only.
        try {
            $agencyId = self::id($_GET['agency_id'] ?? null, 'agency_id');
            $purpose = $_GET['listing_purpose'] ?? 'all';
            if (!is_string($purpose) || !in_array($purpose, ['all', 'sale', 'rent'], true)) {
                throw new CustomerApiFailure('invalid_request', 'listing_purpose must be all, sale or rent.', 400);
            }
            $saleAfter = self::id($_GET['sale_after_id'] ?? '0', 'sale_after_id', true);
            $rentAfter = self::id($_GET['rent_after_id'] ?? '0', 'rent_after_id', true);
            $limit = $_GET['limit'] ?? '50';
            if (!is_string($limit) || !preg_match('/\A[1-9][0-9]{0,2}\z/D', $limit) || (int)$limit > self::MAX_PAGE_SIZE) {
                throw new CustomerApiFailure('invalid_request', 'limit must be between 1 and 100.', 400);
            }
            $limit = (int)$limit;
            $db = new CustomerDatabase(true);
            $db->requireColumns('agency', ['id', 'name']);
            $agencies = $db->select('SELECT id,name FROM agency WHERE id=? LIMIT 2', [$agencyId]);
            if (count($agencies) !== 1) throw new CustomerApiFailure('agency_not_found', 'Agency was not found in this ERP.', 404);
            $agency = $agencies[0];

            $sales = [];
            $salesHasMore = false;
            $salesTotalBookings = 0;
            $salesPartyRows = 0;
            $nextSaleAfter = $saleAfter;
            if ($purpose !== 'rent') {
                $db->requireColumns('pro_payment_booking', ['id', 'property_id', 'sale_type', 'locked']);
                $db->requireColumns('dealer_log', ['id', 'booking_id', 'credit_ledger_id', 'dealer_related_to']);
                $db->requireColumns('ledger', ['id', 'agency', 'name']);
                $bookingColumns = $db->columns('pro_payment_booking');
                $salesBase = ' FROM pro_payment_booking b JOIN dealer_log d ON d.booking_id=b.id'
                    .' JOIN ledger l ON l.id=d.credit_ledger_id WHERE l.agency=? AND d.dealer_related_to IN (\'buyer\',\'seller\')';
                $totals = $db->select('SELECT COUNT(DISTINCT b.id) AS booking_count,COUNT(*) AS party_rows'.$salesBase, [$agencyId]);
                $salesTotalBookings = (int)($totals[0]['booking_count'] ?? 0);
                $salesPartyRows = (int)($totals[0]['party_rows'] ?? 0);
                $sales = $db->select(
                    'SELECT b.id AS booking_id,b.property_id,b.sale_type,b.locked,'
                    .self::optional($bookingColumns, 'company_id', 'company_id').','
                    .self::optional($bookingColumns, 'transfer_date', 'transfer_date').','
                    .self::optional($bookingColumns, 'final_rate', 'sale_amount').','
                    .'d.id AS dealer_log_id,d.dealer_related_to AS party_side,l.id AS dealer_ledger_id,l.name AS dealer_name,l.agency AS agency_id'
                    .$salesBase.' AND d.id>? ORDER BY d.id ASC LIMIT '.($limit + 1),
                    [$agencyId, $saleAfter]
                );
                $salesHasMore = count($sales) > $limit;
                if ($salesHasMore) array_pop($sales);
                foreach ($sales as $row) $nextSaleAfter = (string)$row['dealer_log_id'];
            }

            $rentals = [];
            $rentHasMore = false;
            $rentTotal = 0;
            $nextRentAfter = $rentAfter;
            if ($purpose !== 'sale') {
                $checkinColumns = $db->columns('m_check_in');
                $configuredAgencyColumn = ApiEnvironment::get('SMP_API_RENT_AGENCY_COLUMN');
                $agencyColumn = null;
                if ($configuredAgencyColumn !== '') {
                    if (!in_array($configuredAgencyColumn, ['agency_id', 'agency'], true)) {
                        throw new CustomerApiFailure('rent_schema_unavailable', 'Rental agency configuration is invalid.', 503);
                    }
                    if (isset($checkinColumns[$configuredAgencyColumn])) $agencyColumn = $configuredAgencyColumn;
                } else {
                    foreach (['agency_id', 'agency'] as $candidate) if (isset($checkinColumns[$candidate])) { $agencyColumn = $candidate; break; }
                }
                if ($agencyColumn === null) throw new CustomerApiFailure('rent_schema_unavailable', 'The ERP check-in agency field is unavailable.', 503);
                $db->requireColumns('m_check_in', ['id', 'property_no', 'status', 'locked']);
                $rentSelect = ['id AS checkin_id','property_no AS property_id','status','locked',$agencyColumn.' AS agency_id'];
                foreach (['company_id','sub_property_no','type','date','start_date','end_date','rent','security_fee'] as $column) {
                    if (isset($checkinColumns[$column])) $rentSelect[] = '`'.$column.'`';
                }
                $rentBase = ' FROM m_check_in WHERE `'.$agencyColumn.'`=?';
                $rentTotal = (int)$db->select('SELECT COUNT(*) AS total'.$rentBase, [$agencyId])[0]['total'];
                $rentals = $db->select('SELECT '.implode(',', $rentSelect).$rentBase.' AND id>? ORDER BY id ASC LIMIT '.($limit + 1), [$agencyId, $rentAfter]);
                $rentHasMore = count($rentals) > $limit;
                if ($rentHasMore) array_pop($rentals);
                foreach ($rentals as $row) $nextRentAfter = (string)$row['checkin_id'];
            }

            JsonResponse::send(200, [
                'api_version' => 'v1',
                'agency' => ['id' => (string)$agency['id'], 'name' => (string)$agency['name']],
                'listing_purpose' => $purpose,
                'sales' => ['booking_count' => $salesTotalBookings, 'party_row_count' => $salesPartyRows, 'records' => $sales,
                    'next_after_id' => $nextSaleAfter, 'has_more' => $salesHasMore],
                'rentals' => ['record_count' => $rentTotal, 'records' => $rentals,
                    'next_after_id' => $nextRentAfter, 'has_more' => $rentHasMore],
            ]);
        } catch (CustomerApiFailure $error) {
            JsonResponse::send($error->status, ['error' => ['code' => $error->errorCode, 'message' => $error->getMessage()]]);
        } catch (\Throwable $error) {
            error_log('[SMP API] Agency performance unavailable type='.get_class($error));
            JsonResponse::send(503, ['error' => ['code' => 'agency_performance_unavailable', 'message' => 'Agency performance data is temporarily unavailable.']]);
        }
    }
}
